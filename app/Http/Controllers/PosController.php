<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Unit;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\Setting;
use App\Services\MidtransException;
use App\Services\MidtransService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class PosController extends Controller
{
    public function index()
    {
        $products = Product::with(['category', 'unit'])->where('stok', '>', 0)->get();
        $categories = Category::all();
        $units = Unit::all();
        return view('pos.index', compact('products', 'categories', 'units'));
    }

    public function getProductByBarcode($barcode)
    {
        $product = Product::with(['category', 'unit'])->where('barcode', $barcode)->first();

        if (!$product) {
            return response()->json(['status' => 'error', 'message' => 'Produk tidak ditemukan!'], 404);
        }

        return response()->json(['status' => 'success', 'data' => $product]);
    }

    public function quickStoreProduct(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nama_produk' => 'required|string|max:255',
            'barcode' => 'required|string|unique:tb_products,barcode',
            'category_id' => 'required|exists:tb_categories,id',
            'unit_id' => 'required|exists:tb_units,id',
            'harga_jual' => 'required|numeric|min:0',
            'stok' => 'required|integer|min:1',
            'stok_minimal' => 'nullable|integer|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => $validator->errors()->first()
            ], 422);
        }

        $product = Product::create([
            'nama_produk' => $request->nama_produk,
            'barcode' => $request->barcode,
            'category_id' => $request->category_id,
            'unit_id' => $request->unit_id,
            'harga_jual' => $request->harga_jual,
            'stok' => $request->stok,
            'stok_minimal' => $request->stok_minimal ?? 5,
        ]);

        $product->load(['category', 'unit']);

        return response()->json([
            'status' => 'success',
            'message' => 'Produk berhasil ditambahkan!',
            'data' => $product
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|integer|distinct|exists:tb_products,id',
            'items.*.qty' => 'required|integer|min:1',
            'bayar' => 'required|integer|min:0',
            'metode_pembayaran' => 'required|in:cash,qris,gopay,shopeepay',
        ]);

        $method = $validated['metode_pembayaran'];
        $midtrans = app(MidtransService::class);
        $isOnlinePayment = in_array($method, ['qris', 'gopay', 'shopeepay'], true);

        if ($isOnlinePayment && !$midtrans->isConfigured()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Midtrans belum dikonfigurasi. Isi MIDTRANS_SERVER_KEY di file .env.',
            ], 503);
        }

        $transaction = DB::transaction(function () use ($validated, $method) {
            $totalHarga = 0;
            $itemsToProcess = [];

            $items = collect($validated['items'])->sortBy('id');

            foreach ($items as $item) {
                $product = Product::query()->whereKey($item['id'])->lockForUpdate()->first();

                if (!$product) {
                    throw ValidationException::withMessages([
                        'items' => 'Salah satu produk tidak lagi tersedia.',
                    ]);
                }

                $availableStock = $product->stok - $this->pendingReservedQuantity($product->id);

                if ($availableStock < $item['qty']) {
                    throw ValidationException::withMessages([
                        'items' => "Stok tersedia untuk {$product->nama_produk} tidak mencukupi (tersedia: {$availableStock}).",
                    ]);
                }

                $hargaSatuan = (int) round((float) $product->harga_jual);
                $subtotal = $hargaSatuan * $item['qty'];
                $totalHarga += $subtotal;

                $itemsToProcess[] = [
                    'product' => $product,
                    'qty' => $item['qty'],
                    'harga_satuan' => $hargaSatuan,
                    'subtotal' => $subtotal,
                ];
            }

            $bayar = $method === 'cash' ? $validated['bayar'] : 0;

            if ($method === 'cash' && $bayar < $totalHarga) {
                throw ValidationException::withMessages([
                    'bayar' => 'Nominal pembayaran kurang dari total harga.',
                ]);
            }

            $transaction = Transaction::create([
                'no_nota' => 'INV-' . Str::upper((string) Str::uuid()),
                'user_id' => auth()->id(),
                'total_harga' => $totalHarga,
                'bayar' => $bayar,
                'kembali' => $method === 'cash' ? $bayar - $totalHarga : 0,
                'metode_pembayaran' => $method,
                'status_pembayaran' => $method === 'cash' ? 'paid' : 'pending',
            ]);

            foreach ($itemsToProcess as $item) {
                TransactionDetail::create([
                    'transaction_id' => $transaction->id,
                    'product_id' => $item['product']->id,
                    'harga_satuan' => $item['harga_satuan'],
                    'jumlah' => $item['qty'],
                    'subtotal' => $item['subtotal'],
                ]);

                if ($method === 'cash') {
                    $item['product']->decrement('stok', $item['qty']);
                }
            }

            return $transaction->load('details.product');
        });

        if ($isOnlinePayment) {
            try {
                $payment = match ($method) {
                    'qris' => $midtrans->createQrisTransaction($transaction),
                    'gopay' => $midtrans->createGopayTransaction($transaction),
                    'shopeepay' => $midtrans->createShopeePayTransaction(
                        $transaction,
                        route('pos.payment.finish-query', ['order_id' => $transaction->no_nota])
                    ),
                };

                $transaction->update([
                    'payment_data' => json_encode($payment, JSON_THROW_ON_ERROR),
                ]);
            } catch (MidtransException $exception) {
                Log::error('Midtrans checkout initialization failed.', [
                    'transaction_id' => $transaction->id,
                    'reservation_released' => $exception->shouldReleaseReservation,
                    'error' => $exception->getMessage(),
                ]);

                if ($exception->shouldReleaseReservation) {
                    $this->releasePendingReservation($transaction->id);
                }

                return response()->json([
                    'status' => 'error',
                    'message' => $exception->getMessage(),
                ], 502);
            } catch (\JsonException $exception) {
                Log::error('Unable to store Midtrans payment data.', [
                    'transaction_id' => $transaction->id,
                    'payment_method' => $method,
                    'error' => $exception->getMessage(),
                ]);

                return response()->json([
                    'status' => 'error',
                    'message' => 'Data pembayaran tidak dapat disimpan. Periksa status transaksi sebelum mencoba kembali.',
                ], 500);
            }

            return response()->json([
                'status' => 'success',
                'message' => match ($method) {
                    'qris' => 'Transaksi dibuat. Pindai QRIS untuk menyelesaikan pembayaran.',
                    'gopay' => 'Transaksi dibuat. Pindai kode QR atau lanjutkan melalui GoPay.',
                    'shopeepay' => 'Transaksi dibuat. Lanjutkan pembayaran melalui ShopeePay.',
                },
                'transaction_id' => $transaction->id,
                'no_nota' => $transaction->no_nota,
                'payment_url' => $method === 'shopeepay'
                    ? $payment['redirect_url']
                    : route('pos.payment.finish', $transaction->id),
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Transaksi tunai berhasil diproses.',
            'transaction_id' => $transaction->id,
            'no_nota' => $transaction->no_nota,
        ]);
    }

    public function paymentStatus(Transaction $transaction)
    {
        return view('pos.payment-status', compact('transaction'));
    }

    public function paymentFinish(Request $request)
    {
        $orderId = $request->query('order_id');

        abort_unless(is_string($orderId) && $orderId !== '', 404);

        $transaction = Transaction::query()
            ->where('no_nota', $orderId)
            ->firstOrFail();

        return view('pos.payment-status', compact('transaction'));
    }

    public function qrisImage(Transaction $transaction, MidtransService $midtrans)
    {
        if (
            !in_array($transaction->metode_pembayaran, ['qris', 'gopay'], true) ||
            $transaction->status_pembayaran !== 'pending' ||
            !$transaction->paymentQrCodeUrl()
        ) {
            abort(404);
        }

        try {
            $qrCode = $midtrans->getQrisQrCodeImage($transaction->paymentQrCodeUrl());
        } catch (MidtransException $exception) {
            Log::warning('Unable to retrieve Midtrans QRIS image.', [
                'transaction_id' => $transaction->id,
                'error' => $exception->getMessage(),
            ]);

            return response()->json(['message' => 'Kode QR belum dapat dimuat. Coba muat ulang halaman.'], 502);
        }

        return response($qrCode['image'], 200, [
            'Content-Type' => $qrCode['content_type'],
            'Cache-Control' => 'private, max-age=60',
        ]);
    }

    public function printReceipt($id)
    {
        $transaction = Transaction::with(['details.product', 'user'])->findOrFail($id);

        if ($transaction->status_pembayaran !== 'paid') {
            return redirect()
                ->route('pos.payment.finish', $transaction->id)
                ->with('warning', 'Struk hanya tersedia setelah pembayaran dikonfirmasi.');
        }

        $setting = Setting::first();
        return view('pos.receipt', compact('transaction', 'setting'));
    }

    private function releasePendingReservation(int $transactionId): void
    {
        DB::transaction(function () use ($transactionId) {
            $transaction = Transaction::query()
                ->whereKey($transactionId)
                ->lockForUpdate()
                ->first();

            if (!$transaction || $transaction->status_pembayaran !== 'pending') {
                return;
            }

            $transaction->update(['status_pembayaran' => 'failed']);
        });
    }

    private function pendingReservedQuantity(int $productId): int
    {
        return (int) TransactionDetail::query()
            ->where('product_id', $productId)
            ->whereHas('transaction', function ($query) {
                $query->whereIn('metode_pembayaran', ['qris', 'gopay', 'shopeepay'])
                    ->where('status_pembayaran', 'pending')
                    ->where(function ($query) {
                        $query->whereNotNull('payment_data')
                            ->orWhereNull('snap_token')
                            ->orWhere('snap_token', 'like', Transaction::QRIS_PENDING_REFERENCE_PREFIX . '%');
                    });
            })
            ->sum('jumlah');
    }
}
