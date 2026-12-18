<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MidtransPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.midtrans.is_production' => false]);
    }

    public function test_pos_page_offers_qris_payment(): void
    {
        [$user] = $this->createCashierAndProduct();

        $this->actingAs($user)
            ->get(route('pos.index'))
            ->assertOk()
            ->assertSee('QRIS Universal')
            ->assertSee('GoPay')
            ->assertSee('ShopeePay');
    }

    public function test_finish_redirect_does_not_trust_payment_status_from_query_string(): void
    {
        [$user] = $this->createCashierAndProduct();
        $transaction = Transaction::create([
            'no_nota' => 'INV-FINISH-001',
            'user_id' => $user->id,
            'total_harga' => 10000,
            'bayar' => 0,
            'kembali' => 0,
            'metode_pembayaran' => 'qris',
            'status_pembayaran' => 'pending',
        ]);

        $this->actingAs($user)
            ->get(route('pos.payment.finish-query', [
                'order_id' => $transaction->no_nota,
                'transaction_status' => 'settlement',
            ]))
            ->assertOk()
            ->assertSee('Menunggu pembayaran');

        $this->assertDatabaseHas('tb_transactions', [
            'id' => $transaction->id,
            'status_pembayaran' => 'pending',
        ]);
    }

    public function test_qris_checkout_requires_a_server_key_before_reserving_stock(): void
    {
        config(['services.midtrans.server_key' => null]);

        [$user, $product] = $this->createCashierAndProduct();

        $this->actingAs($user)->postJson(route('pos.checkout'), [
            'items' => [['id' => $product->id, 'qty' => 1]],
            'bayar' => 10000,
            'metode_pembayaran' => 'qris',
        ])->assertStatus(503);

        $this->assertDatabaseCount('tb_transactions', 0);
        $this->assertDatabaseHas('tb_products', [
            'id' => $product->id,
            'stok' => 5,
        ]);
    }

    public function test_cash_checkout_still_completes_and_calculates_change(): void
    {
        [$user, $product] = $this->createCashierAndProduct();

        $response = $this->actingAs($user)->postJson(route('pos.checkout'), [
            'items' => [['id' => $product->id, 'qty' => 1]],
            'bayar' => 12000,
            'metode_pembayaran' => 'cash',
        ]);

        $response->assertOk()->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('tb_transactions', [
            'metode_pembayaran' => 'cash',
            'status_pembayaran' => 'paid',
            'total_harga' => 10000,
            'bayar' => 12000,
            'kembali' => 2000,
        ]);
        $this->assertDatabaseHas('tb_products', [
            'id' => $product->id,
            'stok' => 4,
        ]);
    }

    public function test_qris_pending_checkout_does_not_decrement_product_stock(): void
    {
        config(['services.midtrans.server_key' => 'sandbox-server-key']);

        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => Http::response([
                'transaction_id' => 'midtrans-qris-001',
                'actions' => [
                    [
                        'name' => 'generate-qr-code',
                        'url' => 'https://api.sandbox.midtrans.com/v2/qris/midtrans-qris-001/qr-code',
                    ],
                ],
            ], 201),
        ]);

        [$user, $product] = $this->createCashierAndProduct();

        $response = $this->actingAs($user)->postJson(route('pos.checkout'), [
            'items' => [['id' => $product->id, 'qty' => 2]],
            'bayar' => 20000,
            'metode_pembayaran' => 'qris',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('payment_url', route('pos.payment.finish', Transaction::first()->id));

        $this->assertDatabaseHas('tb_transactions', [
            'metode_pembayaran' => 'qris',
            'status_pembayaran' => 'pending',
            'total_harga' => 20000,
            'bayar' => 0,
            'payment_data' => json_encode([
                'qr_code_url' => 'https://api.sandbox.midtrans.com/v2/qris/midtrans-qris-001/qr-code',
            ]),
        ]);
        $this->assertDatabaseHas('tb_products', [
            'id' => $product->id,
            'stok' => 5,
        ]);

        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://api.sandbox.midtrans.com/v2/charge'
            && $request['payment_type'] === 'qris'
            && $request['qris']['acquirer'] === 'gopay'
            && $request['transaction_details']['gross_amount'] === 20000
        );

        $this->actingAs($user)->postJson(route('pos.checkout'), [
            'items' => [['id' => $product->id, 'qty' => 4]],
            'bayar' => 40000,
            'metode_pembayaran' => 'cash',
        ])->assertUnprocessable()->assertJsonValidationErrors('items');

        $this->assertDatabaseHas('tb_products', [
            'id' => $product->id,
            'stok' => 5,
        ]);
    }

    public function test_qris_provider_level_error_releases_reservation_and_shows_safe_message(): void
    {
        config(['services.midtrans.server_key' => 'sandbox-server-key']);

        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => Http::response([
                'status_code' => '402',
                'status_message' => 'QRIS acquirer is not active',
                'id' => 'private-provider-error-id',
            ], 200),
        ]);

        [$user, $product] = $this->createCashierAndProduct(stock: 5);

        $this->actingAs($user)->postJson(route('pos.checkout'), [
            'items' => [['id' => $product->id, 'qty' => 2]],
            'bayar' => 20000,
            'metode_pembayaran' => 'qris',
        ])->assertStatus(502)
            ->assertJsonPath(
                'message',
                'Midtrans menolak pembayaran qris. Ringkasan respons Midtrans: '
                    . 'status_code=402; status_message=QRIS acquirer is not active; '
                    . 'fields=status_code, status_message, id.'
            )
            ->assertDontSee('private-provider-error-id');

        $this->assertSame('failed', Transaction::firstOrFail()->status_pembayaran);
        $this->assertDatabaseHas('tb_products', [
            'id' => $product->id,
            'stok' => 5,
        ]);
    }

    public function test_qris_checkout_accepts_v2_qr_action_in_production(): void
    {
        config([
            'services.midtrans.server_key' => 'Mid-server-test',
            'services.midtrans.is_production' => true,
        ]);

        Http::fake([
            'https://api.midtrans.com/v2/charge' => Http::response([
                'actions' => [
                    [
                        'name' => 'generate-qr-code-v2',
                        'url' => 'https://api.midtrans.com/v4/qris/gopay/QRIS-001/qr-code',
                    ],
                ],
            ], 201),
        ]);

        [$user, $product] = $this->createCashierAndProduct();

        $this->actingAs($user)->postJson(route('pos.checkout'), [
            'items' => [['id' => $product->id, 'qty' => 1]],
            'bayar' => 10000,
            'metode_pembayaran' => 'qris',
        ])->assertOk();

        $this->assertSame(
            'https://api.midtrans.com/v4/qris/gopay/QRIS-001/qr-code',
            Transaction::firstOrFail()->paymentQrCodeUrl()
        );
    }

    public function test_invalid_qris_action_returns_safe_format_diagnostics(): void
    {
        config(['services.midtrans.server_key' => 'sandbox-server-key']);

        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => Http::response([
                'status_code' => '201',
                'transaction_status' => 'pending',
                'payment_type' => 'qris',
                'transaction_id' => 'private-transaction-id',
            ], 201),
        ]);

        [$user, $product] = $this->createCashierAndProduct();

        $this->actingAs($user)->postJson(route('pos.checkout'), [
            'items' => [['id' => $product->id, 'qty' => 1]],
            'bayar' => 10000,
            'metode_pembayaran' => 'qris',
        ])->assertStatus(502)
            ->assertJsonPath(
                'message',
                'Respons QRIS Midtrans tidak berisi URL kode QR yang valid. '
                    .'Midtrans tidak mengirim daftar actions QR. '
                    .'Ringkasan respons Midtrans: status_code=201; transaction_status=pending; payment_type=qris; '
                    .'fields=status_code, transaction_status, payment_type, transaction_id. '
                    .'Status pembayaran perlu diperiksa.'
            )
            ->assertDontSee('private-transaction-id');
    }

    public function test_gopay_checkout_creates_qr_and_deeplink_without_deducting_stock(): void
    {
        config(['services.midtrans.server_key' => 'sandbox-server-key']);

        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => Http::response([
                'transaction_id' => 'midtrans-gopay-001',
                'actions' => [
                    [
                        'name' => 'generate-qr-code-v2',
                        'url' => 'https://merchants-app.sbx.midtrans.com//v4/qris/gopay/QR-001/qr-code',
                    ],
                    [
                        'name' => 'deeplink-redirect',
                        'url' => 'gojek://gopay/merchanttransfer?tref=123&amount=10000',
                    ],
                ],
            ], 201),
        ]);

        [$user, $product] = $this->createCashierAndProduct();

        $response = $this->actingAs($user)->postJson(route('pos.checkout'), [
            'items' => [['id' => $product->id, 'qty' => 1]],
            'bayar' => 10000,
            'metode_pembayaran' => 'gopay',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('payment_url', route('pos.payment.finish', Transaction::first()->id));

        $transaction = Transaction::firstOrFail();
        $this->assertSame('gopay', $transaction->metode_pembayaran);
        $this->assertSame(
            'https://merchants-app.sbx.midtrans.com/v4/qris/gopay/QR-001/qr-code',
            $transaction->paymentQrCodeUrl()
        );
        $this->assertSame(
            'gojek://gopay/merchanttransfer?tref=123&amount=10000',
            $transaction->paymentDeeplinkUrl()
        );
        $this->assertDatabaseHas('tb_products', [
            'id' => $product->id,
            'stok' => 5,
        ]);

        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://api.sandbox.midtrans.com/v2/charge'
            && $request['payment_type'] === 'gopay'
            && $request['transaction_details']['gross_amount'] === 10000
            && ! isset($request['gopay'])
        );

        $this->actingAs($user)->postJson(route('pos.checkout'), [
            'items' => [['id' => $product->id, 'qty' => 5]],
            'bayar' => 50000,
            'metode_pembayaran' => 'cash',
        ])->assertUnprocessable()->assertJsonValidationErrors('items');
    }

    public function test_gopay_checkout_normalizes_legacy_sandbox_qr_host(): void
    {
        config(['services.midtrans.server_key' => 'sandbox-server-key']);

        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => Http::response([
                'actions' => [
                    [
                        'name' => 'generate-qr-code',
                        'url' => 'https://api.sandbox.veritrans.co.id/v2/gopay/legacy-gopay-001/qr-code',
                    ],
                ],
            ], 201),
        ]);

        [$user, $product] = $this->createCashierAndProduct();

        $this->actingAs($user)->postJson(route('pos.checkout'), [
            'items' => [['id' => $product->id, 'qty' => 1]],
            'bayar' => 10000,
            'metode_pembayaran' => 'gopay',
        ])->assertOk();

        $this->assertSame(
            'https://api.sandbox.midtrans.com/v2/gopay/legacy-gopay-001/qr-code',
            Transaction::firstOrFail()->paymentQrCodeUrl()
        );
    }

    public function test_gopay_falls_back_when_qr_code_v2_action_is_not_allowed(): void
    {
        config(['services.midtrans.server_key' => 'sandbox-server-key']);

        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => Http::response([
                'actions' => [
                    [
                        'name' => 'generate-qr-code-v2',
                        'url' => 'https://simulator.sandbox.midtrans.com/v4/qris/gopay/ignored/qr-code',
                    ],
                    [
                        'name' => 'generate-qr-code',
                        'url' => 'https://api.sandbox.midtrans.com/v2/gopay/gopay-fallback-001/qr-code',
                    ],
                ],
            ], 201),
        ]);

        [$user, $product] = $this->createCashierAndProduct();

        $this->actingAs($user)->postJson(route('pos.checkout'), [
            'items' => [['id' => $product->id, 'qty' => 1]],
            'bayar' => 10000,
            'metode_pembayaran' => 'gopay',
        ])->assertOk();

        $this->assertSame(
            'https://api.sandbox.midtrans.com/v2/gopay/gopay-fallback-001/qr-code',
            Transaction::firstOrFail()->paymentQrCodeUrl()
        );
    }

    public function test_invalid_gopay_qr_action_returns_safe_format_diagnostics(): void
    {
        config(['services.midtrans.server_key' => 'sandbox-server-key']);

        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => Http::response([
                'actions' => [
                    [
                        'name' => 'generate-qr-code-v2',
                        'url' => 'https://unexpected.example/private-qr-token/qr-code',
                    ],
                ],
            ], 201),
        ]);

        [$user, $product] = $this->createCashierAndProduct();

        $this->actingAs($user)->postJson(route('pos.checkout'), [
            'items' => [['id' => $product->id, 'qty' => 1]],
            'bayar' => 10000,
            'metode_pembayaran' => 'gopay',
        ])->assertStatus(502)
            ->assertJsonPath(
                'message',
                'Respons GoPay Midtrans tidak berisi URL kode QR yang valid. '
                    .'Aksi diterima: generate-qr-code-v2 @ unexpected.example unrecognized. '
                    .'Ringkasan respons Midtrans: fields=actions. '
                    .'Status pembayaran perlu diperiksa.'
            )
            ->assertDontSee('private-qr-token');
    }

    public function test_shopeepay_checkout_uses_snap_with_only_shopeepay_enabled(): void
    {
        config(['services.midtrans.server_key' => 'sandbox-server-key']);

        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token-001-123456',
            ], 201),
        ]);

        [$user, $product] = $this->createCashierAndProduct();

        $response = $this->actingAs($user)->postJson(route('pos.checkout'), [
            'items' => [['id' => $product->id, 'qty' => 1]],
            'bayar' => 10000,
            'metode_pembayaran' => 'shopeepay',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('payment_url', 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-001-123456');

        $transaction = Transaction::firstOrFail();
        $this->assertSame('shopeepay', $transaction->metode_pembayaran);
        $this->assertSame(
            'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-001-123456',
            $transaction->paymentRedirectUrl()
        );
        $this->assertDatabaseHas('tb_products', [
            'id' => $product->id,
            'stok' => 5,
        ]);

        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://app.sandbox.midtrans.com/snap/v1/transactions'
            && $request['enabled_payments'] === ['shopeepay']
            && $request['transaction_details']['gross_amount'] === 10000
        );
    }

    public function test_qris_image_is_fetched_server_side_without_exposing_server_key(): void
    {
        config(['services.midtrans.server_key' => 'sandbox-server-key']);

        Http::fake([
            'https://api.sandbox.midtrans.com/v2/qris/midtrans-qris-002/qr-code' => Http::response(
                'fake-png-data',
                200,
                ['Content-Type' => 'image/png']
            ),
        ]);

        [$user] = $this->createCashierAndProduct();
        $transaction = Transaction::create([
            'no_nota' => 'INV-QR-IMAGE-001',
            'user_id' => $user->id,
            'total_harga' => 10000,
            'bayar' => 0,
            'kembali' => 0,
            'metode_pembayaran' => 'qris',
            'status_pembayaran' => 'pending',
            'snap_token' => 'https://api.sandbox.midtrans.com/v2/qris/midtrans-qris-002/qr-code',
        ]);

        $this->actingAs($user)
            ->get(route('pos.payment.qris-image', $transaction->id))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertContent('fake-png-data');

        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://api.sandbox.midtrans.com/v2/qris/midtrans-qris-002/qr-code'
            && $request->hasHeader('Authorization')
        );
    }

    public function test_gopay_qr_image_is_fetched_server_side(): void
    {
        config(['services.midtrans.server_key' => 'sandbox-server-key']);

        Http::fake([
            'https://merchants-app.sbx.midtrans.com/v4/qris/gopay/QR-IMAGE-001/qr-code' => Http::response(
                'fake-gopay-png',
                200,
                ['Content-Type' => 'image/png']
            ),
        ]);

        [$user] = $this->createCashierAndProduct();
        $transaction = Transaction::create([
            'no_nota' => 'INV-GOPAY-IMAGE-001',
            'user_id' => $user->id,
            'total_harga' => 10000,
            'bayar' => 0,
            'kembali' => 0,
            'metode_pembayaran' => 'gopay',
            'status_pembayaran' => 'pending',
            'payment_data' => json_encode([
                'qr_code_url' => 'https://merchants-app.sbx.midtrans.com//v4/qris/gopay/QR-IMAGE-001/qr-code',
            ]),
        ]);

        $this->actingAs($user)
            ->get(route('pos.payment.qris-image', $transaction->id))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertContent('fake-gopay-png');
    }

    public function test_midtrans_settlement_marks_payment_paid_and_notification_is_idempotent(): void
    {
        config(['services.midtrans.server_key' => 'sandbox-server-key']);

        [$user, $product] = $this->createCashierAndProduct(stock: 5);
        $transaction = Transaction::create([
            'no_nota' => 'INV-WEBHOOK-001',
            'user_id' => $user->id,
            'total_harga' => 10000,
            'bayar' => 0,
            'kembali' => 0,
            'metode_pembayaran' => 'qris',
            'status_pembayaran' => 'pending',
            'snap_token' => Transaction::QRIS_PENDING_REFERENCE_PREFIX
                .'https://api.sandbox.midtrans.com/v2/qris/midtrans-qris-003/qr-code',
        ]);
        TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'product_id' => $product->id,
            'harga_satuan' => 10000,
            'jumlah' => 1,
            'subtotal' => 10000,
        ]);

        $notification = $this->signedNotification([
            'order_id' => $transaction->no_nota,
            'status_code' => '200',
            'gross_amount' => '10000.00',
            'transaction_status' => 'settlement',
            'payment_type' => 'qris',
        ]);

        $this->postJson(route('midtrans.notification'), $notification)->assertOk();
        $this->postJson(route('midtrans.notification'), $notification)->assertOk();

        $this->assertDatabaseHas('tb_transactions', [
            'id' => $transaction->id,
            'status_pembayaran' => 'paid',
            'bayar' => 10000,
            'kembali' => 0,
        ]);
        $this->assertDatabaseHas('tb_products', [
            'id' => $product->id,
            'stok' => 4,
        ]);
    }

    public function test_gopay_settlement_decrements_stock_once(): void
    {
        config(['services.midtrans.server_key' => 'sandbox-server-key']);

        [$user, $product] = $this->createCashierAndProduct(stock: 5);
        $transaction = Transaction::create([
            'no_nota' => 'INV-GOPAY-SETTLE-001',
            'user_id' => $user->id,
            'total_harga' => 10000,
            'bayar' => 0,
            'kembali' => 0,
            'metode_pembayaran' => 'gopay',
            'status_pembayaran' => 'pending',
            'payment_data' => json_encode([
                'qr_code_url' => 'https://api.sandbox.midtrans.com/v2/gopay/gopay-settle/qr-code',
            ]),
        ]);
        TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'product_id' => $product->id,
            'harga_satuan' => 10000,
            'jumlah' => 1,
            'subtotal' => 10000,
        ]);
        $notification = $this->signedNotification([
            'order_id' => $transaction->no_nota,
            'status_code' => '200',
            'gross_amount' => '10000.00',
            'transaction_status' => 'settlement',
            'payment_type' => 'gopay',
        ]);

        $this->postJson(route('midtrans.notification'), $notification)->assertOk();
        $this->postJson(route('midtrans.notification'), $notification)->assertOk();

        $this->assertDatabaseHas('tb_transactions', [
            'id' => $transaction->id,
            'metode_pembayaran' => 'gopay',
            'status_pembayaran' => 'paid',
        ]);
        $this->assertDatabaseHas('tb_products', [
            'id' => $product->id,
            'stok' => 4,
        ]);
    }

    public function test_expired_pending_payment_does_not_change_product_stock(): void
    {
        config(['services.midtrans.server_key' => 'sandbox-server-key']);

        [$user, $product] = $this->createCashierAndProduct(stock: 5);
        $transaction = Transaction::create([
            'no_nota' => 'INV-WEBHOOK-002',
            'user_id' => $user->id,
            'total_harga' => 10000,
            'bayar' => 0,
            'kembali' => 0,
            'metode_pembayaran' => 'qris',
            'status_pembayaran' => 'pending',
            'snap_token' => Transaction::QRIS_PENDING_REFERENCE_PREFIX
                .'https://api.sandbox.midtrans.com/v2/qris/midtrans-qris-004/qr-code',
        ]);
        TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'product_id' => $product->id,
            'harga_satuan' => 10000,
            'jumlah' => 1,
            'subtotal' => 10000,
        ]);

        $notification = $this->signedNotification([
            'order_id' => $transaction->no_nota,
            'status_code' => '202',
            'gross_amount' => '10000.00',
            'transaction_status' => 'expire',
            'payment_type' => 'qris',
        ]);

        $this->postJson(route('midtrans.notification'), $notification)->assertOk();
        $this->postJson(route('midtrans.notification'), $notification)->assertOk();

        $this->assertDatabaseHas('tb_transactions', [
            'id' => $transaction->id,
            'status_pembayaran' => 'expired',
        ]);
        $this->assertDatabaseHas('tb_products', [
            'id' => $product->id,
            'stok' => 5,
        ]);
    }

    public function test_expired_legacy_qris_payment_restores_stock_deducted_by_old_checkout(): void
    {
        config(['services.midtrans.server_key' => 'sandbox-server-key']);

        [$user, $product] = $this->createCashierAndProduct(stock: 4);
        $transaction = Transaction::create([
            'no_nota' => 'INV-WEBHOOK-LEGACY-001',
            'user_id' => $user->id,
            'total_harga' => 10000,
            'bayar' => 0,
            'kembali' => 0,
            'metode_pembayaran' => 'qris',
            'status_pembayaran' => 'pending',
            'snap_token' => 'https://api.sandbox.midtrans.com/v2/qris/legacy-001/qr-code',
        ]);
        TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'product_id' => $product->id,
            'harga_satuan' => 10000,
            'jumlah' => 1,
            'subtotal' => 10000,
        ]);

        $notification = $this->signedNotification([
            'order_id' => $transaction->no_nota,
            'status_code' => '202',
            'gross_amount' => '10000.00',
            'transaction_status' => 'expire',
            'payment_type' => 'qris',
        ]);

        $this->postJson(route('midtrans.notification'), $notification)->assertOk();

        $this->assertDatabaseHas('tb_products', [
            'id' => $product->id,
            'stok' => 5,
        ]);
    }

    public function test_midtrans_rejection_releases_stock_reservation(): void
    {
        config(['services.midtrans.server_key' => 'sandbox-server-key']);

        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => Http::response([
                'error_messages' => ['Unauthorized'],
            ], 401),
        ]);

        [$user, $product] = $this->createCashierAndProduct();

        $this->actingAs($user)->postJson(route('pos.checkout'), [
            'items' => [['id' => $product->id, 'qty' => 1]],
            'bayar' => 10000,
            'metode_pembayaran' => 'qris',
        ])->assertStatus(502);

        $this->assertDatabaseHas('tb_transactions', [
            'metode_pembayaran' => 'qris',
            'status_pembayaran' => 'failed',
        ]);
        $this->assertDatabaseHas('tb_products', [
            'id' => $product->id,
            'stok' => 5,
        ]);
    }

    public function test_midtrans_notification_rejects_invalid_signature(): void
    {
        config(['services.midtrans.server_key' => 'sandbox-server-key']);

        $this->postJson(route('midtrans.notification'), [
            'order_id' => 'INV-INVALID',
            'status_code' => '200',
            'gross_amount' => '10000.00',
            'signature_key' => 'invalid',
            'transaction_status' => 'settlement',
        ])->assertForbidden();
    }

    private function createCashierAndProduct(int $stock = 5): array
    {
        $user = User::create([
            'name' => 'Test Cashier',
            'username' => 'cashier-test',
            'password' => bcrypt('password'),
            'role' => 'kasir',
        ]);
        $category = Category::create([
            'nama_kategori' => 'Test Category',
            'slug' => 'test-category',
        ]);
        $unit = Unit::create(['nama_satuan' => 'Pcs']);
        $product = Product::create([
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'barcode' => 'TEST-001',
            'nama_produk' => 'Test Product',
            'harga_jual' => 10000,
            'stok' => $stock,
            'stok_minimal' => 1,
        ]);

        return [$user, $product];
    }

    private function signedNotification(array $notification): array
    {
        $notification['signature_key'] = hash(
            'sha512',
            $notification['order_id'].
                $notification['status_code'].
                $notification['gross_amount'].
                'sandbox-server-key'
        );

        return $notification;
    }
}
