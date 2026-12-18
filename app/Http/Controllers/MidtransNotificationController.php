<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Transaction;
use App\Services\MidtransService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MidtransNotificationController extends Controller
{
    public function __invoke(Request $request, MidtransService $midtrans): JsonResponse
    {
        $notification = $request->all();

        if (!$midtrans->hasValidSignature($notification)) {
            return response()->json(['message' => 'Tanda tangan notifikasi Midtrans tidak valid.'], 403);
        }

        $result = DB::transaction(function () use ($notification, $midtrans) {
            $transaction = Transaction::query()
                ->where('no_nota', $notification['order_id'])
                ->lockForUpdate()
                ->first();

            if (!$transaction) {
                return 'not_found';
            }

            if (!$midtrans->amountsMatch($notification['gross_amount'], $transaction->total_harga)) {
                return 'amount_mismatch';
            }

            if ($transaction->status_pembayaran !== 'pending') {
                return 'unchanged';
            }

            $newStatus = match ($notification['transaction_status'] ?? null) {
                'settlement' => 'paid',
                'capture' => match ($notification['fraud_status'] ?? null) {
                    'accept' => 'paid',
                    'deny' => 'failed',
                    default => null,
                },
                'expire' => 'expired',
                'cancel', 'deny', 'failure' => 'failed',
                default => null,
            };

            if ($newStatus === null || $newStatus === 'pending') {
                return 'unchanged';
            }

            if ($newStatus === 'paid') {
                if (!$transaction->stockWasDeductedAtCheckout()) {
                    foreach ($transaction->details()->orderBy('product_id')->get() as $detail) {
                        $product = Product::query()
                            ->whereKey($detail->product_id)
                            ->lockForUpdate()
                            ->firstOrFail();

                        $remainingStock = $product->stok - $detail->jumlah;

                        if ($remainingStock < 0) {
                            Log::critical('Paid QRIS transaction exceeds current product stock.', [
                                'transaction_id' => $transaction->id,
                                'product_id' => $product->id,
                                'stock' => $product->stok,
                                'paid_quantity' => $detail->jumlah,
                            ]);
                            $remainingStock = 0;
                        }

                        $product->update(['stok' => $remainingStock]);
                    }
                }

                $transaction->update([
                    'status_pembayaran' => 'paid',
                    'bayar' => $transaction->total_harga,
                    'kembali' => 0,
                ]);

                return 'updated';
            }

            if ($transaction->stockWasDeductedAtCheckout()) {
                foreach ($transaction->details()->orderBy('product_id')->get() as $detail) {
                    $product = Product::query()
                        ->whereKey($detail->product_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $product->increment('stok', $detail->jumlah);
                }
            }

            $transaction->update(['status_pembayaran' => $newStatus]);

            return 'updated';
        });

        return match ($result) {
            'not_found' => response()->json(['message' => 'Transaksi tidak ditemukan.'], 404),
            'amount_mismatch' => response()->json(['message' => 'Nominal notifikasi tidak sesuai transaksi.'], 422),
            default => response()->json(['message' => 'Notifikasi Midtrans diterima.']),
        };
    }

}
