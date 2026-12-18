<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

class TransactionController extends Controller
{
    public function index()
    {
        $transactions = Transaction::with(['user', 'details.product'])->latest()->paginate(15);
        return view('transactions.index', compact('transactions'));
    }

    public function destroy(Transaction $transaction)
    {
        abort_unless(auth()->user()->role === 'admin', 403);

        $deleted = DB::transaction(function () use ($transaction) {
            $transaction = Transaction::query()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!in_array($transaction->status_pembayaran, ['pending', 'failed', 'expired'], true)) {
                return false;
            }

            if ($transaction->status_pembayaran === 'pending' && $transaction->stockWasDeductedAtCheckout()) {
                foreach ($transaction->details()->orderBy('product_id')->get() as $detail) {
                    $product = Product::query()
                        ->whereKey($detail->product_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $product->increment('stok', $detail->jumlah);
                }
            }

            $transaction->delete();

            return true;
        });

        if (!$deleted) {
            return redirect()
                ->route('transactions.index')
                ->with('error', 'Hanya transaksi pending, gagal, atau kedaluwarsa yang dapat dihapus.');
        }

        return redirect()
            ->route('transactions.index')
            ->with('success', 'Riwayat transaksi berhasil dihapus.');
    }
}
