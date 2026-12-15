<?php

namespace Tests\Feature;

use App\Models\MyId;
use App\Models\MyIdEarning;
use App\Models\MyIdPayout;
use App\Models\User;
use App\Services\MonthlyPayoutLedgerService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminWithdrawalsMyIdQueueTest extends TestCase
{
    private User $admin;
    private User $moderator;
    private User $regularUser;
    private string $adminToken;
    private string $modToken;
    private string $userToken;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('my_id_provider_payout_settings');
        Schema::dropIfExists('my_id_extra_earnings');
        Schema::dropIfExists('my_id_payouts');
        Schema::dropIfExists('my_id_earnings');
        Schema::dropIfExists('my_id_payout_rules');
        Schema::dropIfExists('completed_tasks');
        Schema::dropIfExists('chargebacks');
        Schema::dropIfExists('offerwalls');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('my_ids');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('username')->unique();
            $table->string('email')->unique();
            $table->enum('role', ['admin', 'moderator', 'user'])->default('user');
            $table->string('my_id')->nullable()->index();
            $table->string('ip', 45)->nullable();
            $table->string('country')->nullable();
            $table->decimal('balance', 12, 2)->default(0);
            $table->unsignedInteger('level')->default(1);
            $table->boolean('ban')->default(false);
            $table->timestamp('email_verified_at')->nullable();
            $table->string('user_avatar')->nullable();
            $table->boolean('profile_setup_completed')->default(false);
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('my_ids', function (Blueprint $table): void {
            $table->id();
            $table->string('my_id_code')->unique();
            $table->string('friendly_name')->nullable();
            $table->string('label')->nullable();
            $table->string('saved_payment_method')->nullable();
            $table->json('saved_payment_details')->nullable();
            $table->timestamp('payment_method_updated_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('my_id_provider_payout_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('provider_key')->unique();
            $table->string('provider_name');
            $table->unsignedSmallInteger('payout_term_days')->default(30);
            $table->boolean('is_held')->default(false);
            $table->string('hold_reason')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('my_id_earnings', function (Blueprint $table): void {
            $table->id();
            $table->string('my_id_code')->index();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('completed_task_id')->nullable();
            $table->string('provider')->nullable();
            $table->string('offer_id')->nullable();
            $table->string('offer_name')->nullable();
            $table->decimal('coin_amount', 12, 2)->default(0);
            $table->decimal('payout_usd', 12, 4)->default(0);
            $table->decimal('usd_bdt_rate', 10, 2)->default(120);
            $table->decimal('payout_bdt', 12, 2)->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('my_id_extra_earnings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('my_id_id')->nullable();
            $table->string('my_id_code')->index();
            $table->string('earning_month', 7)->index();
            $table->decimal('amount_usd', 14, 4)->default(0);
            $table->decimal('usd_bdt_rate', 10, 2)->default(120);
            $table->decimal('amount_bdt', 14, 4)->default(0);
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('my_id_payouts', function (Blueprint $table): void {
            $table->id();
            $table->string('my_id_code')->index();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('payout_month', 7)->index();
            $table->unsignedInteger('total_offers')->default(0);
            $table->decimal('offers_usd', 14, 4)->default(0);
            $table->decimal('offers_bdt', 14, 4)->default(0);
            $table->decimal('extra_usd', 14, 4)->default(0);
            $table->decimal('extra_bdt', 14, 4)->default(0);
            $table->decimal('held_usd', 14, 4)->default(0);
            $table->decimal('held_bdt', 14, 4)->default(0);
            $table->decimal('net60_pending_usd', 14, 4)->default(0);
            $table->decimal('net60_pending_bdt', 14, 4)->default(0);
            $table->decimal('payable_usd', 14, 4)->default(0);
            $table->decimal('payable_bdt', 14, 4)->default(0);
            $table->decimal('paid_usd', 14, 4)->default(0);
            $table->decimal('paid_bdt', 14, 4)->default(0);
            $table->json('hold_breakdown')->nullable();
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->date('net30_release_date')->nullable();
            $table->date('net60_release_date')->nullable();
            $table->decimal('total_usd', 12, 2)->default(0);
            $table->decimal('total_bdt', 12, 2)->default(0);
            $table->string('payment_method')->nullable();
            $table->json('payment_details')->nullable();
            $table->string('status')->default('running');
            $table->text('admin_notes')->nullable();
            $table->string('payment_reference')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedBigInteger('completed_by')->nullable();
            $table->timestamps();
        });

        $this->admin = User::forceCreate([
            'name' => 'Admin User',
            'username' => 'admin_wq',
            'email' => 'admin_wq@example.com',
            'role' => 'admin',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
        ]);

        MyId::create([
            'my_id_code' => '#1010',
            'friendly_name' => 'Zahidul Team',
            'is_active' => true,
        ]);

        MyId::create([
            'my_id_code' => '#1020',
            'friendly_name' => 'NoMethod Team',
            'is_active' => true,
        ]);

        $this->moderator = User::forceCreate([
            'name' => 'Mod 1010',
            'username' => 'mod_1010',
            'email' => 'mod1010@example.com',
            'role' => 'moderator',
            'my_id' => '#1010',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
        ]);

        $this->regularUser = User::forceCreate([
            'name' => 'Regular Worker',
            'username' => 'worker_wq',
            'email' => 'worker_wq@example.com',
            'role' => 'user',
            'my_id' => '#1010',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
        ]);

        $this->adminToken = auth('api')->login($this->admin);
        $this->modToken = auth('api')->login($this->moderator);
        $this->userToken = auth('api')->login($this->regularUser);
        auth('api')->forgetUser();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_elapsed_net30_month_auto_feeds_into_withdrawals_queue_serial_by_serial_even_without_payment_method(): void
    {
        // November 2026 earnings (period_end = 2026-11-30, net30_release_date = 2026-12-30)
        MyIdEarning::create([
            'my_id_code' => '#1020',
            'user_id' => $this->regularUser->id,
            'provider' => 'notik',
            'offer_name' => 'App Install',
            'coin_amount' => 100,
            'payout_usd' => 15.00,
            'usd_bdt_rate' => 120,
            'payout_bdt' => 1800.00,
            'completed_at' => '2026-11-15 12:00:00',
        ]);

        MyIdEarning::create([
            'my_id_code' => '#1010',
            'user_id' => $this->regularUser->id,
            'provider' => 'torox',
            'offer_name' => 'Survey',
            'coin_amount' => 50,
            'payout_usd' => 25.00,
            'usd_bdt_rate' => 120,
            'payout_bdt' => 3000.00,
            'completed_at' => '2026-11-20 15:00:00',
        ]);

        // Set clock to 2026-12-31 00:05 UTC (Net-30 elapsed) and issue fresh admin token for that timestamp
        Carbon::setTestNow(Carbon::create(2026, 12, 31, 0, 5, 0, 'UTC'));
        $token = auth('api')->login($this->admin);
        auth('api')->forgetUser();

        $res = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/admin/withdrawals/my-id-queue');

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('counts.processing', 2);

        $data = $res->json('data');
        $this->assertCount(2, $data);

        // Ordered serial-by-serial: #1010 (SL #1) then #1020 (SL #2)
        $this->assertSame(1, $data[0]['serial_no']);
        $this->assertSame('#1010', $data[0]['my_id_code']);
        $this->assertSame('2026-11', $data[0]['payout_month']);
        $this->assertSame('processing', $data[0]['status']);
        $this->assertTrue($data[0]['payment_method_missing']);
        $this->assertEquals(25.00, $data[0]['due_usd']);

        $this->assertSame(2, $data[1]['serial_no']);
        $this->assertSame('#1020', $data[1]['my_id_code']);
        $this->assertTrue($data[1]['payment_method_missing']);
        $this->assertEquals(15.00, $data[1]['due_usd']);
    }

    public function test_admin_can_edit_payment_method_and_toggle_manual_hold_preserved_across_sync(): void
    {
        MyIdEarning::create([
            'my_id_code' => '#1010',
            'user_id' => $this->regularUser->id,
            'provider' => 'notik',
            'offer_name' => 'Offer A',
            'coin_amount' => 100,
            'payout_usd' => 30.00,
            'usd_bdt_rate' => 120,
            'payout_bdt' => 3600.00,
            'completed_at' => '2026-11-10 10:00:00',
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 31, 0, 5, 0, 'UTC'));
        $token = auth('api')->login($this->admin);
        auth('api')->forgetUser();
        MonthlyPayoutLedgerService::syncMonthlyCycles();

        $payout = MyIdPayout::where('my_id_code', '#1010')->where('payout_month', '2026-11')->firstOrFail();

        // Admin edits payment method + puts row on manual hold
        $patchRes = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson("/api/admin/withdrawals/my-id-queue/{$payout->id}", [
                'payment_method' => 'bkash',
                'payment_details' => ['mobile_number' => '01711223344'],
                'update_saved_method' => true,
                'status' => 'on_hold',
                'admin_notes' => 'Verify traffic quality',
            ]);

        $patchRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'on_hold')
            ->assertJsonPath('data.payment_method', 'bkash');

        // Re-running MonthlyPayoutLedgerService::syncMonthlyCycles() MUST respect manual on_hold
        MonthlyPayoutLedgerService::syncMonthlyCycles();
        $this->assertSame('on_hold', $payout->fresh()->status);

        // Should appear in on_hold tab and NOT in processing tab
        $holdQueue = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/admin/withdrawals/my-id-queue?status=on_hold');
        $holdQueue->assertOk()->assertJsonCount(1, 'data');
        $this->assertFalse($holdQueue->json('data.0.payment_method_missing'));

        // Saved payment method synced to MyId profile
        $this->assertSame('bkash', MyId::where('my_id_code', '#1010')->first()->saved_payment_method);

        // Release back to processing
        $releaseRes = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson("/api/admin/withdrawals/my-id-queue/{$payout->id}", [
                'status' => 'processing',
                'admin_notes' => 'Approved for payout',
            ]);
        $releaseRes->assertOk()->assertJsonPath('data.status', 'processing');
    }

    public function test_marking_paid_from_queue_settles_and_reflects_in_moderator_payouts(): void
    {
        MyIdEarning::create([
            'my_id_code' => '#1010',
            'user_id' => $this->regularUser->id,
            'provider' => 'notik',
            'offer_name' => 'Offer B',
            'coin_amount' => 100,
            'payout_usd' => 40.00,
            'usd_bdt_rate' => 120,
            'payout_bdt' => 4800.00,
            'completed_at' => '2026-11-12 08:00:00',
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 31, 0, 5, 0, 'UTC'));
        $adminToken = auth('api')->login($this->admin);
        $modToken = auth('api')->login($this->moderator);
        auth('api')->forgetUser();
        MonthlyPayoutLedgerService::syncMonthlyCycles();

        $payout = MyIdPayout::where('my_id_code', '#1010')->where('payout_month', '2026-11')->firstOrFail();

        $payRes = $this->actingAs($this->admin, 'api')
            ->postJson("/api/admin/my-id-payouts/{$payout->id}/mark-paid", [
                'payment_reference' => 'TXN-QUEUE-999',
                'admin_notes' => 'Settled via Withdrawals Queue',
            ]);

        $payRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'completed');

        // Verify Moderator Payouts API immediately reflects Paid
        $modRes = $this->actingAs($this->moderator, 'api')
            ->getJson('/api/moderator/payouts');

        $modRes->assertOk();
        $ledger = collect($modRes->json('data.ledger'));
        $novRow = $ledger->firstWhere('payout_month', '2026-11');
        $this->assertNotNull($novRow);
        $this->assertSame('completed', $novRow['status']);
        $this->assertEquals(40.00, $novRow['paid_usd']);
    }

    public function test_non_admin_users_and_moderators_receive_403_on_queue_endpoints(): void
    {
        $this->withHeader('Authorization', 'Bearer ' . $this->modToken)
            ->getJson('/api/admin/withdrawals/my-id-queue')
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer ' . $this->userToken)
            ->getJson('/api/admin/withdrawals/my-id-queue')
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer ' . $this->modToken)
            ->patchJson('/api/admin/withdrawals/my-id-queue/1', ['status' => 'on_hold'])
            ->assertStatus(403);
    }
}
