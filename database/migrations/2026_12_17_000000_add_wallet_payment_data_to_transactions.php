<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tb_transactions', function (Blueprint $table) {
            $table->text('payment_data')->nullable();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE tb_transactions MODIFY metode_pembayaran ENUM('cash', 'qris', 'transfer', 'gopay', 'shopeepay') NOT NULL DEFAULT 'cash'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE tb_transactions MODIFY metode_pembayaran ENUM('cash', 'qris', 'transfer') NOT NULL DEFAULT 'cash'");
        }

        Schema::table('tb_transactions', function (Blueprint $table) {
            $table->dropColumn('payment_data');
        });
    }
};
