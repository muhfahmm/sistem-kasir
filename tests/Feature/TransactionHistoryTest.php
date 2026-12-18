<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_delete_failed_or_expired_transaction_history(): void
    {
        $admin = $this->createUser('admin');
        $product = $this->createProduct();
        $transaction = $this->createTransaction($admin, 'failed');
        TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'product_id' => $product->id,
            'harga_satuan' => 10000,
            'jumlah' => 2,
            'subtotal' => 20000,
        ]);

        $this->actingAs($admin)
            ->delete(route('transactions.destroy', $transaction))
            ->assertRedirect(route('transactions.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('tb_transactions', ['id' => $transaction->id]);
        $this->assertDatabaseMissing('tb_transaction_details', ['transaction_id' => $transaction->id]);
        $this->assertDatabaseHas('tb_products', [
            'id' => $product->id,
            'stok' => 7,
        ]);
    }

    public function test_admin_can_delete_pending_transaction_and_release_its_reservation(): void
    {
        $admin = $this->createUser('admin');
        $product = $this->createProduct();
        $transaction = $this->createTransaction($admin, 'pending');
        $transaction->update([
            'snap_token' => Transaction::QRIS_PENDING_REFERENCE_PREFIX
                . 'https://api.sandbox.midtrans.com/v2/qris/pending-history/qr-code',
        ]);
        TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'product_id' => $product->id,
            'harga_satuan' => 10000,
            'jumlah' => 2,
            'subtotal' => 20000,
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('transactions.destroy', $transaction))
            ->assertSee('Hapus');

        $this->delete(route('transactions.destroy', $transaction))
            ->assertRedirect(route('transactions.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('tb_transactions', ['id' => $transaction->id]);
        $this->assertDatabaseMissing('tb_transaction_details', ['transaction_id' => $transaction->id]);
        $this->assertDatabaseHas('tb_products', [
            'id' => $product->id,
            'stok' => 7,
        ]);
    }

    public function test_deleting_legacy_pending_transaction_restores_stock_deducted_by_old_checkout(): void
    {
        $admin = $this->createUser('admin');
        $product = $this->createProduct();
        $product->update(['stok' => 5]);
        $transaction = $this->createTransaction($admin, 'pending');
        $transaction->update([
            'snap_token' => 'https://api.sandbox.midtrans.com/v2/qris/legacy-history/qr-code',
        ]);
        TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'product_id' => $product->id,
            'harga_satuan' => 10000,
            'jumlah' => 2,
            'subtotal' => 20000,
        ]);
        $product->update(['stok' => 3]);

        $this->actingAs($admin)
            ->delete(route('transactions.destroy', $transaction))
            ->assertRedirect(route('transactions.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('tb_products', [
            'id' => $product->id,
            'stok' => 5,
        ]);
    }

    public function test_admin_cannot_delete_paid_transaction(): void
    {
        $admin = $this->createUser('admin');

        $transaction = $this->createTransaction($admin, 'paid');

        $this->actingAs($admin)
            ->delete(route('transactions.destroy', $transaction))
            ->assertRedirect(route('transactions.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('tb_transactions', ['id' => $transaction->id]);
    }

    public function test_cashier_cannot_delete_transaction_history(): void
    {
        $cashier = $this->createUser('kasir');
        $transaction = $this->createTransaction($cashier, 'failed');

        $this->actingAs($cashier)
            ->delete(route('transactions.destroy', $transaction))
            ->assertForbidden();

        $this->assertDatabaseHas('tb_transactions', ['id' => $transaction->id]);
    }

    private function createUser(string $role): User
    {
        return User::create([
            'name' => ucfirst($role),
            'username' => $role . '-history-test',
            'password' => bcrypt('password'),
            'role' => $role,
        ]);
    }

    private function createTransaction(User $user, string $status): Transaction
    {
        return Transaction::create([
            'no_nota' => 'INV-HISTORY-' . strtoupper($status) . '-' . uniqid(),
            'user_id' => $user->id,
            'total_harga' => 10000,
            'bayar' => $status === 'paid' ? 10000 : 0,
            'kembali' => 0,
            'metode_pembayaran' => 'qris',
            'status_pembayaran' => $status,
        ]);
    }

    private function createProduct(): Product
    {
        $category = Category::create([
            'nama_kategori' => 'Test Category',
            'slug' => 'history-test-category',
        ]);
        $unit = Unit::create(['nama_satuan' => 'Pcs']);

        return Product::create([
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'barcode' => 'HISTORY-TEST-001',
            'nama_produk' => 'Test Product',
            'harga_jual' => 10000,
            'stok' => 7,
            'stok_minimal' => 1,
        ]);
    }
}
