<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    use HasFactory;

    public const QRIS_PENDING_REFERENCE_PREFIX = 'qris-pending:';

    protected $table = 'tb_transactions';

    protected $fillable = [
        'no_nota',
        'user_id',
        'total_harga',
        'bayar',
        'kembali',
        'metode_pembayaran',
        'status_pembayaran',
        'snap_token',
        'payment_data',
        'catatan'
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function details()
    {
        return $this->hasMany(TransactionDetail::class);
    }

    public function qrisCodeUrl(): ?string
    {
        if (!is_string($this->snap_token)) {
            return null;
        }

        if (str_starts_with($this->snap_token, self::QRIS_PENDING_REFERENCE_PREFIX)) {
            return substr($this->snap_token, strlen(self::QRIS_PENDING_REFERENCE_PREFIX));
        }

        return preg_match(
            '#^https://api(?:\.sandbox)?\.midtrans\.com/v[24]/qris/[^/]+/qr-code$#',
            $this->snap_token
        ) === 1 ? $this->snap_token : null;
    }

    public function paymentData(): array
    {
        if (!is_string($this->payment_data) || $this->payment_data === '') {
            return [];
        }

        $paymentData = json_decode($this->payment_data, true);

        return is_array($paymentData) ? $paymentData : [];
    }

    public function paymentQrCodeUrl(): ?string
    {
        $qrCodeUrl = $this->paymentData()['qr_code_url'] ?? null;

        return is_string($qrCodeUrl) ? $qrCodeUrl : $this->qrisCodeUrl();
    }

    public function paymentDeeplinkUrl(): ?string
    {
        $url = $this->paymentData()['deeplink_url'] ?? null;

        return is_string($url) ? $url : null;
    }

    public function paymentRedirectUrl(): ?string
    {
        $url = $this->paymentData()['redirect_url'] ?? null;

        return is_string($url) ? $url : null;
    }

    public function stockWasDeductedAtCheckout(): bool
    {
        if (filled($this->payment_data)) {
            return false;
        }

        return filled($this->snap_token)
            && !str_starts_with($this->snap_token, self::QRIS_PENDING_REFERENCE_PREFIX);
    }
}
