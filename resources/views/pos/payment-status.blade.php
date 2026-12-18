@extends('layouts.app')

@section('title', 'Status Pembayaran')

@section('content')
<div class="max-w-xl mx-auto bg-white border border-slate-200 rounded-2xl p-8 shadow-sm text-center">
    @if(session('warning'))
        <div class="mb-5 p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm">
            {{ session('warning') }}
        </div>
    @endif

    @if($transaction->status_pembayaran === 'paid')
        <div class="mx-auto mb-4 w-14 h-14 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center">
            <i class="fa-solid fa-check text-2xl"></i>
        </div>
        <h1 class="text-xl font-black text-slate-900">Pembayaran berhasil</h1>
        <p class="mt-2 text-sm text-slate-500">Pembayaran nota {{ $transaction->no_nota }} telah dikonfirmasi Midtrans.</p>
        <a href="{{ route('pos.receipt', $transaction->id) }}" class="mt-6 inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 text-white text-sm font-bold hover:bg-emerald-700">
            <i class="fa-solid fa-print"></i> Cetak struk
        </a>
    @elseif($transaction->status_pembayaran === 'pending')
        <div class="mx-auto mb-4 w-14 h-14 rounded-full bg-amber-100 text-amber-700 flex items-center justify-center">
            <i class="fa-solid fa-clock text-2xl"></i>
        </div>
        <h1 class="text-xl font-black text-slate-900">Menunggu pembayaran</h1>
        @if($transaction->metode_pembayaran === 'shopeepay')
            <p class="mt-2 text-sm text-slate-500">Selesaikan pembayaran melalui ShopeePay. Status transaksi akan diperbarui setelah Midtrans menerima konfirmasi.</p>
            @if($transaction->paymentRedirectUrl())
                <a href="{{ $transaction->paymentRedirectUrl() }}" class="mt-5 inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-orange-500 text-white text-sm font-bold hover:bg-orange-600">
                    <i class="fa-solid fa-arrow-up-right-from-square"></i> Lanjutkan ke ShopeePay
                </a>
            @endif
        @elseif($transaction->metode_pembayaran === 'gopay')
            <p class="mt-2 text-sm text-slate-500">Buka GoPay atau aplikasi QRIS lain, lalu pilih menu Scan/QRIS. Jika menggunakan ponsel ini, lanjutkan langsung ke aplikasi GoPay. Jangan gunakan kamera atau Google Lens.</p>
        @else
            <p class="mt-2 text-sm text-slate-500">Buka GoPay, DANA, ShopeePay, atau aplikasi lain yang mendukung QRIS, lalu pilih menu Scan/QRIS. Jangan gunakan kamera atau Google Lens karena kode QRIS bukan tautan web.</p>
        @endif
        @if(in_array($transaction->metode_pembayaran, ['qris', 'gopay'], true) && $transaction->paymentQrCodeUrl())
            <div class="mx-auto mt-5 w-64 h-64 border border-slate-200 rounded-xl flex items-center justify-center">
                <img
                    src="{{ route('pos.payment.qris-image', $transaction->id) }}"
                    alt="Kode pembayaran {{ strtoupper($transaction->metode_pembayaran) }} untuk transaksi {{ $transaction->no_nota }}"
                    class="w-60 h-60"
                >
            </div>
        @endif
        @if($transaction->metode_pembayaran === 'gopay' && $transaction->paymentDeeplinkUrl())
            <a href="{{ $transaction->paymentDeeplinkUrl() }}" class="mt-4 inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 text-white text-sm font-bold hover:bg-emerald-700">
                <i class="fa-solid fa-mobile-screen-button"></i> Buka GoPay
            </a>
        @endif
        <p class="mt-4 text-xs text-slate-400">Nota {{ $transaction->no_nota }}</p>
        <script>
            window.setTimeout(() => window.location.reload(), 5000);
        </script>
    @else
        <div class="mx-auto mb-4 w-14 h-14 rounded-full bg-rose-100 text-rose-700 flex items-center justify-center">
            <i class="fa-solid fa-circle-xmark text-2xl"></i>
        </div>
        <h1 class="text-xl font-black text-slate-900">Pembayaran tidak berhasil</h1>
        <p class="mt-2 text-sm text-slate-500">Status transaksi: {{ strtoupper($transaction->status_pembayaran) }}.</p>
        <p class="mt-4 text-xs text-slate-400">Nota {{ $transaction->no_nota }}</p>
    @endif

    <a href="{{ route('pos.index') }}" class="mt-6 inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-100 text-slate-700 text-sm font-bold hover:bg-slate-200">
        Kembali ke kasir
    </a>
</div>
@endsection
