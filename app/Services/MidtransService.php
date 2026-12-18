<?php

namespace App\Services;

use App\Models\Transaction;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MidtransService
{
    public function isConfigured(): bool
    {
        return filled(config('services.midtrans.server_key'));
    }

    public function createQrisTransaction(Transaction $transaction): array
    {
        $payload = [
            'payment_type' => 'qris',
            'transaction_details' => [
                'order_id' => $transaction->no_nota,
                'gross_amount' => (int) round((float) $transaction->total_harga),
            ],
            'item_details' => $this->transactionItems($transaction),
            'qris' => [
                'acquirer' => 'gopay',
            ],
        ];

        $response = $this->sendChargeRequest($transaction, 'qris', $payload);
        $qrCodeUrl = $this->firstValidApiActionUrl($response, ['generate-qr-code-v2', 'generate-qr-code']);

        if ($qrCodeUrl === null) {
            $actionDiagnostics = $this->actionDiagnostics($response);
            $responseDiagnostics = $this->chargeResponseDiagnostics($response);
            Log::warning('Midtrans QRIS response did not contain a recognized QR code action.', [
                'transaction_id' => $transaction->id,
                'actions' => $actionDiagnostics,
                'response' => $responseDiagnostics,
            ]);

            throw new MidtransException(
                'Respons QRIS Midtrans tidak berisi URL kode QR yang valid. '
                    .$this->formatActionDiagnostics($actionDiagnostics)
                    .' '.$this->formatChargeResponseDiagnostics($responseDiagnostics)
                    .' Status pembayaran perlu diperiksa.',
                false
            );
        }

        return [
            'qr_code_url' => $qrCodeUrl,
        ];
    }

    public function createGopayTransaction(Transaction $transaction): array
    {
        $response = $this->sendChargeRequest($transaction, 'gopay', [
            'payment_type' => 'gopay',
            'transaction_details' => [
                'order_id' => $transaction->no_nota,
                'gross_amount' => (int) round((float) $transaction->total_harga),
            ],
            'item_details' => $this->transactionItems($transaction),
        ]);

        $qrCodeUrl = $this->firstValidApiActionUrl($response, ['generate-qr-code-v2', 'generate-qr-code']);

        if ($qrCodeUrl === null) {
            $actionDiagnostics = $this->actionDiagnostics($response);
            $responseDiagnostics = $this->chargeResponseDiagnostics($response);
            Log::warning('Midtrans GoPay response did not contain a recognized QR code action.', [
                'transaction_id' => $transaction->id,
                'actions' => $actionDiagnostics,
                'response' => $responseDiagnostics,
            ]);

            throw new MidtransException(
                'Respons GoPay Midtrans tidak berisi URL kode QR yang valid. '
                    .$this->formatActionDiagnostics($actionDiagnostics)
                    .' '.$this->formatChargeResponseDiagnostics($responseDiagnostics)
                    .' Status pembayaran perlu diperiksa.',
                false
            );
        }

        $deeplinkUrl = $this->actionUrl($response, ['deeplink-redirect']);

        return [
            'qr_code_url' => $qrCodeUrl,
            'deeplink_url' => is_string($deeplinkUrl) && $this->isValidGopayDeeplink($deeplinkUrl)
                ? $deeplinkUrl
                : null,
        ];
    }

    public function createShopeePayTransaction(Transaction $transaction, string $finishUrl): array
    {
        $serverKey = config('services.midtrans.server_key');

        if (! filled($serverKey)) {
            throw new MidtransException('Midtrans belum dikonfigurasi. Isi MIDTRANS_SERVER_KEY di .env.');
        }

        $payload = [
            'transaction_details' => [
                'order_id' => $transaction->no_nota,
                'gross_amount' => (int) round((float) $transaction->total_harga),
            ],
            'item_details' => $this->transactionItems($transaction),
            'enabled_payments' => ['shopeepay'],
            'callbacks' => [
                'finish' => $finishUrl,
            ],
        ];

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withBasicAuth($serverKey, '')
                ->connectTimeout(5)
                ->timeout(20)
                ->post($this->snapBaseUrl().'/snap/v1/transactions', $payload);
        } catch (ConnectionException $exception) {
            throw new MidtransException(
                'Koneksi ke Midtrans terputus. Status permintaan belum dapat dipastikan; periksa transaksi sebelum mencoba kembali.',
                false,
                $exception
            );
        }

        if (! $response->successful()) {
            $status = $response->status();

            Log::warning('Midtrans Snap rejected a ShopeePay transaction request.', [
                'transaction_id' => $transaction->id,
                'http_status' => $status,
            ]);

            $message = in_array($status, [401, 403], true)
                ? "Midtrans menolak akses Snap (HTTP {$status}). Pastikan Server Key memiliki izin Snap Checkout: Write dan ShopeePay aktif pada akun."
                : 'Midtrans menolak pembayaran ShopeePay. Periksa payload dan status aktivasi channel.';

            throw new MidtransException($message);
        }

        $redirectUrl = $response->json('redirect_url');

        if (! is_string($redirectUrl) || ! $this->isValidSnapRedirectUrl($redirectUrl)) {
            $token = $response->json('token');

            if (is_string($token) && preg_match('/^[A-Za-z0-9-]{16,128}$/', $token) === 1) {
                $redirectUrl = $this->snapBaseUrl().'/snap/v2/vtweb/'.$token;
            }
        }

        if (! is_string($redirectUrl) || ! $this->isValidSnapRedirectUrl($redirectUrl)) {
            $parsedRedirect = is_string($redirectUrl) ? parse_url($redirectUrl) : false;
            $responseData = $response->json();
            Log::warning('Midtrans Snap response did not contain a valid ShopeePay redirect URL.', [
                'transaction_id' => $transaction->id,
                'response_keys' => is_array($responseData) ? array_keys($responseData) : [],
                'redirect_host' => is_array($parsedRedirect) ? ($parsedRedirect['host'] ?? null) : null,
                'redirect_path' => is_array($parsedRedirect) ? ($parsedRedirect['path'] ?? null) : null,
            ]);

            throw new MidtransException(
                'Respons ShopeePay Midtrans tidak berisi URL pembayaran yang valid. Status pembayaran perlu diperiksa.',
                false
            );
        }

        return [
            'redirect_url' => $redirectUrl,
        ];
    }

    public function getQrisQrCodeImage(string $qrCodeUrl): array
    {
        $serverKey = config('services.midtrans.server_key');
        $qrCodeUrl = $this->normalizeApiUrl($qrCodeUrl);

        if (! filled($serverKey) || $qrCodeUrl === null) {
            throw new MidtransException('URL kode pembayaran atau konfigurasi Server Key tidak valid.');
        }

        try {
            $response = Http::accept('image/png')
                ->withBasicAuth($serverKey, '')
                ->connectTimeout(5)
                ->timeout(15)
                ->get($qrCodeUrl);
        } catch (ConnectionException $exception) {
            throw new MidtransException('Tidak dapat mengambil gambar kode pembayaran dari Midtrans.', false, $exception);
        }

        $contentType = $response->header('Content-Type', '');
        if (! $response->successful() || ! str_starts_with($contentType, 'image/')) {
            throw new MidtransException('Midtrans gagal mengembalikan gambar kode pembayaran.', false);
        }

        return [
            'image' => $response->body(),
            'content_type' => $contentType,
        ];
    }

    public function hasValidSignature(array $notification): bool
    {
        $serverKey = config('services.midtrans.server_key');
        $required = ['order_id', 'status_code', 'gross_amount', 'signature_key'];

        if (! filled($serverKey)) {
            return false;
        }

        foreach ($required as $field) {
            if (! isset($notification[$field]) || ! is_scalar($notification[$field])) {
                return false;
            }
        }

        $expected = hash(
            'sha512',
            $notification['order_id'].
                $notification['status_code'].
                $notification['gross_amount'].
                $serverKey
        );

        return hash_equals($expected, (string) $notification['signature_key']);
    }

    public function amountsMatch(string|int|float $reported, string|int|float $expected): bool
    {
        $reportedAmount = $this->normalizeAmount((string) $reported);
        $expectedAmount = $this->normalizeAmount((string) $expected);

        return $reportedAmount !== null && $reportedAmount === $expectedAmount;
    }

    private function normalizeAmount(string $amount): ?string
    {
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $amount)) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return (ltrim($whole, '0') ?: '0').str_pad($fraction, 2, '0');
    }

    private function coreApiBaseUrl(): string
    {
        return config('services.midtrans.is_production')
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';
    }

    private function snapBaseUrl(): string
    {
        return config('services.midtrans.is_production')
            ? 'https://app.midtrans.com'
            : 'https://app.sandbox.midtrans.com';
    }

    private function transactionItems(Transaction $transaction): array
    {
        $transaction->loadMissing('details.product');

        return $transaction->details->map(fn ($detail) => [
            'id' => (string) $detail->product_id,
            'price' => (int) round((float) $detail->harga_satuan),
            'quantity' => (int) $detail->jumlah,
            'name' => Str::limit($detail->product->nama_produk, 50, ''),
        ])->all();
    }

    private function sendChargeRequest(Transaction $transaction, string $paymentType, array $payload): array
    {
        $serverKey = config('services.midtrans.server_key');

        if (! filled($serverKey)) {
            throw new MidtransException('Midtrans belum dikonfigurasi. Isi MIDTRANS_SERVER_KEY di .env.');
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withBasicAuth($serverKey, '')
                ->connectTimeout(5)
                ->timeout(20)
                ->post($this->coreApiBaseUrl().'/v2/charge', $payload);
        } catch (ConnectionException $exception) {
            throw new MidtransException(
                'Koneksi ke Midtrans terputus. Status permintaan belum dapat dipastikan; periksa transaksi sebelum mencoba kembali.',
                false,
                $exception
            );
        }

        if (! $response->successful()) {
            $status = $response->status();
            $providerErrors = $response->json('error_messages', []);
            $providerErrors = is_array($providerErrors)
                ? array_values(array_filter($providerErrors, 'is_string'))
                : [];
            $providerErrorMessage = implode(' ', array_slice($providerErrors, 0, 3));

            Log::warning('Midtrans Core API rejected a wallet transaction request.', [
                'transaction_id' => $transaction->id,
                'payment_type' => $paymentType,
                'http_status' => $status,
                'provider_errors' => $providerErrors,
            ]);

            $message = in_array($status, [401, 403], true)
                ? "Midtrans menolak akses Core API (HTTP {$status}). Gunakan Server Key dengan izin Core API Write."
                : "Midtrans menolak pembayaran {$paymentType} (HTTP {$status}). "
                    .($providerErrorMessage !== '' ? $providerErrorMessage : 'Periksa payload dan status aktivasi channel.');

            throw new MidtransException($message);
        }

        $responseData = $response->json();

        if (! is_array($responseData)) {
            throw new MidtransException('Respons Core API Midtrans tidak valid. Status pembayaran perlu diperiksa.', false);
        }

        $providerStatusCode = (string) ($responseData['status_code'] ?? '');
        if (in_array($providerStatusCode, ['400', '401', '402', '406', '410'], true)) {
            $responseDiagnostics = $this->chargeResponseDiagnostics($responseData);
            Log::warning('Midtrans Core API returned a provider-level payment error.', [
                'transaction_id' => $transaction->id,
                'payment_type' => $paymentType,
                'response' => $responseDiagnostics,
            ]);

            throw new MidtransException(
                "Midtrans menolak pembayaran {$paymentType}. "
                    . $this->formatChargeResponseDiagnostics($responseDiagnostics)
            );
        }

        return $responseData;
    }

    private function actionUrl(array $response, array $actionNames): ?string
    {
        $actions = $response['actions'] ?? [];

        if (! is_array($actions)) {
            return null;
        }

        foreach ($actionNames as $actionName) {
            foreach ($actions as $action) {
                if (($action['name'] ?? null) === $actionName && is_string($action['url'] ?? null)) {
                    return $action['url'];
                }
            }
        }

        return null;
    }

    private function firstValidApiActionUrl(array $response, array $actionNames): ?string
    {
        foreach ($actionNames as $actionName) {
            $url = $this->actionUrl($response, [$actionName]);

            if ($url === null) {
                continue;
            }

            $normalizedUrl = $this->normalizeApiUrl($url);

            if ($normalizedUrl !== null) {
                return $normalizedUrl;
            }
        }

        return null;
    }

    private function actionDiagnostics(array $response): array
    {
        $actions = $response['actions'] ?? [];

        if (! is_array($actions)) {
            return [];
        }

        $diagnostics = [];
        foreach ($actions as $action) {
            if (! is_array($action)) {
                continue;
            }

            $url = $action['url'] ?? null;
            $parsedUrl = is_string($url) ? parse_url($url) : false;
            $path = is_array($parsedUrl)
                ? preg_replace('#/+#', '/', $parsedUrl['path'] ?? '')
                : '';

            if (preg_match('#^/v2/(qris|gopay)/[^/]+/qr-code$#', $path, $matches) === 1) {
                $pathShape = "/v2/{$matches[1]}/{id}/qr-code";
            } elseif (preg_match('#^/v4/qris/[^/]+/[^/]+/qr-code$#', $path) === 1) {
                $pathShape = '/v4/qris/{acquirer}/{id}/qr-code';
            } else {
                $pathShape = 'unrecognized';
            }

            $diagnostics[] = [
                'name' => is_string($action['name'] ?? null) ? $action['name'] : 'unknown',
                'host' => is_array($parsedUrl) ? strtolower($parsedUrl['host'] ?? '') : '',
                'path_shape' => $pathShape,
            ];
        }

        return $diagnostics;
    }

    private function formatActionDiagnostics(array $diagnostics): string
    {
        if ($diagnostics === []) {
            return 'Midtrans tidak mengirim daftar actions QR.';
        }

        $summaries = array_map(
            fn (array $action) => "{$action['name']} @ {$action['host']} {$action['path_shape']}",
            $diagnostics
        );

        return 'Aksi diterima: '.implode('; ', $summaries).'.';
    }

    private function chargeResponseDiagnostics(array $response): array
    {
        $fields = array_values(array_filter(
            array_keys($response),
            fn ($field) => is_string($field) && preg_match('/^[a-z_]+$/i', $field) === 1
        ));
        $diagnostics = ['fields' => $fields];

        if (is_string($response['status_code'] ?? null) && preg_match('/^\d{3}$/', $response['status_code']) === 1) {
            $diagnostics['status_code'] = $response['status_code'];
        }

        $transactionStatus = strtolower((string) ($response['transaction_status'] ?? ''));
        if (in_array($transactionStatus, [
            'authorize', 'capture', 'settlement', 'pending', 'deny', 'cancel', 'expire', 'failure', 'refund',
            'partial_refund', 'chargeback',
        ], true)) {
            $diagnostics['transaction_status'] = $transactionStatus;
        }

        $paymentType = strtolower((string) ($response['payment_type'] ?? ''));
        if (in_array($paymentType, ['qris', 'gopay'], true)) {
            $diagnostics['payment_type'] = $paymentType;
        }

        $statusMessage = $response['status_message'] ?? null;
        if (is_string($statusMessage)) {
            $statusMessage = strip_tags($statusMessage);
            $statusMessage = preg_replace('/[\r\n\t ]+/', ' ', $statusMessage) ?? '';
            $statusMessage = preg_replace('/\b[A-Za-z0-9_-]{16,}\b/', '[redacted]', $statusMessage) ?? '';
            $statusMessage = preg_replace('/[^\pL\pN .,:;_()\/-]/u', '', $statusMessage) ?? '';
            $statusMessage = Str::limit(trim($statusMessage), 120, '');

            if ($statusMessage !== '') {
                $diagnostics['status_message'] = $statusMessage;
            }
        }

        return $diagnostics;
    }

    private function formatChargeResponseDiagnostics(array $diagnostics): string
    {
        $summary = [];
        foreach (['status_code', 'transaction_status', 'payment_type', 'status_message'] as $field) {
            if (isset($diagnostics[$field])) {
                $summary[] = "{$field}={$diagnostics[$field]}";
            }
        }

        $summary[] = 'fields='.implode(', ', $diagnostics['fields']);

        return 'Ringkasan respons Midtrans: '.implode('; ', $summary).'.';
    }

    private function normalizeApiUrl(string $url): ?string
    {
        $parsedUrl = parse_url($url);
        $expectedHost = config('services.midtrans.is_production')
            ? 'api.midtrans.com'
            : 'api.sandbox.midtrans.com';
        $legacyHost = config('services.midtrans.is_production')
            ? 'api.veritrans.co.id'
            : 'api.sandbox.veritrans.co.id';
        $sandboxMerchantHost = 'merchants-app.sbx.midtrans.com';

        if (
            ! is_array($parsedUrl) ||
            ($parsedUrl['scheme'] ?? null) !== 'https' ||
            ! in_array(
                strtolower($parsedUrl['host'] ?? ''),
                [$expectedHost, $legacyHost, ...(! config('services.midtrans.is_production') ? [$sandboxMerchantHost] : [])],
                true
            ) ||
            isset($parsedUrl['user']) ||
            isset($parsedUrl['pass']) ||
            isset($parsedUrl['port'])
        ) {
            return null;
        }

        $path = preg_replace('#/+#', '/', $parsedUrl['path'] ?? '');
        $validPath = preg_match('#^/v2/(?:qris|gopay)/[^/]+/qr-code$#', $path) === 1
            || preg_match('#^/v4/qris/[^/]+/[^/]+/qr-code$#', $path) === 1;

        if (! $validPath) {
            return null;
        }

        $host = strtolower($parsedUrl['host']);
        if (
            $host === $sandboxMerchantHost &&
            preg_match('#^/v4/qris/[^/]+/[^/]+/qr-code$#', $path) !== 1
        ) {
            return null;
        }

        $query = isset($parsedUrl['query']) ? '?'.$parsedUrl['query'] : '';
        $normalizedHost = $host === $sandboxMerchantHost ? $sandboxMerchantHost : $expectedHost;

        return 'https://'.$normalizedHost.$path.$query;
    }

    private function isValidGopayDeeplink(string $url): bool
    {
        $parsedUrl = parse_url($url);
        $scheme = $parsedUrl['scheme'] ?? null;
        $host = strtolower($parsedUrl['host'] ?? '');

        if ($scheme === 'gojek') {
            return $host === 'gopay' && ($parsedUrl['path'] ?? '') === '/merchanttransfer';
        }

        $trustedHost = in_array($host, ['gopay.co.id', 'gojek.link', 'link.gojek.com'], true)
            || str_ends_with($host, '.gopay.co.id');

        return $scheme === 'https' && $trustedHost;
    }

    private function isValidSnapRedirectUrl(string $url): bool
    {
        $parsedUrl = parse_url($url);
        $expectedHost = config('services.midtrans.is_production')
            ? 'app.midtrans.com'
            : 'app.sandbox.midtrans.com';

        return ($parsedUrl['scheme'] ?? null) === 'https'
            && ($parsedUrl['host'] ?? null) === $expectedHost
            && preg_match('#^/snap/v(?:2/vtweb|3/redirection)/[^/]+$#', $parsedUrl['path'] ?? '') === 1;
    }
}
