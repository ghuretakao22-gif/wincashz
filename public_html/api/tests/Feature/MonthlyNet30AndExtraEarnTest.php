<?php

namespace Tests\Feature;

use App\Models\MyId;
use App\Models\MyIdEarning;
use App\Models\MyIdExtraEarning;
use App\Models\MyIdPayout;
use App\Models\MyIdPayoutRule;
use App\Models\User;
use App\Services\MonthlyPayoutLedgerService;
use App\Services\PayoutRuleSyncService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MonthlyNet30AndExtraEarnTest extends TestCase
{
    private User $admin;
    private User $moderator;
    private User $worker;
    private string $adminToken;
    private string $modToken;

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
            $table->string('label')->nullable();
            $table->string('friendly_name')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('saved_payment_method', 50)->nullable();
            $table->json('saved_payment_details')->nullable();
            $table->timestamp('payment_method_updated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('offerwalls', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->timestamps();
        });

        Schema::create('completed_tasks', function (Blueprint $table): void {
            $table->id();
            $table->string('offer_wall_name');
            $table->unsignedBigInteger('user_id')->default(0);
            $table->string('user_name')->nullable();
            $table->string('transaction_id')->nullable();
            $table->string('offer_name')->nullable();
            $table->string('offer_id')->nullable();
            $table->decimal('revenue', 12, 2)->default(0);
            $table->decimal('currency_reward', 12, 2)->default(0);
            $table->string('ip', 45)->nullable();
            $table->string('country', 100)->nullable();
            $table->timestamps();
        });

        Schema::create('my_id_payout_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('provider')->index();
            $table->string('offer_id')->nullable()->index();
            $table->string('offer_name')->nullable();
            $table->decimal('coin_amount', 14, 4)->index();
            $table->decimal('user_payout_usd', 14, 4);
            $table->decimal('usd_bdt_rate', 10, 2)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('my_id_earnings', function (Blueprint $table): void {
            $table->id();
            $table->string('my_id_code')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('completed_task_id')->unique();
            $table->string('provider');
            $table->string('offer_id')->nullable();
            $table->string('offer_name')->nullable();
            $table->decimal('coin_amount', 14, 4)->default(0);
            $table->decimal('payout_usd', 14, 4)->default(0);
            $table->decimal('usd_bdt_rate', 10, 2)->default(0);
            $table->decimal('payout_bdt', 14, 4)->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('my_id_extra_earnings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('my_id_id')->nullable()->index();
            $table->string('my_id_code', 50)->index();
            $table->string('earning_month', 7)->index();
            $table->decimal('amount_usd', 14, 4)->default(0);
            $table->decimal('usd_bdt_rate', 10, 2)->default(122.00);
            $table->decimal('amount_bdt', 14, 4)->default(0);
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('my_id_provider_payout_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('provider_key', 100)->unique();
            $table->string('provider_name', 150);
            $table->unsignedSmallInteger('payout_term_days')->default(30);
            $table->boolean('is_held')->default(false);
            $table->string('hold_reason', 255)->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('my_id_payouts', function (Blueprint $table): void {
            $table->id();
            $table->string('my_id_code', 50)->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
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
            $table->decimal('total_usd', 14, 2)->default(0);
            $table->decimal('total_bdt', 14, 2)->default(0);
            $table->string('payment_method', 50)->nullable();
            $table->json('payment_details')->nullable();
            $table->string('status', 30)->default('running')->index();
            $table->text('admin_notes')->nullable();
            $table->string('payment_reference', 255)->nullable();
            $table->timestamp('completed_at')->nullable()->index();
            $table->unsignedBigInteger('completed_by')->nullable();
            $table->timestamps();

            $table->unique(['my_id_code', 'payout_month'], 'uniq_my_id_month');
        });

        DB::table('settings')->insert([
            ['name' => 'my_id_system_enabled', 'value' => '1', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'my_id_usd_bdt_rate', 'value' => '122.00', 'created_at' => now(), 'updated_at' => now()],
        ]);

        MyId::create([
            'my_id_code' => '1010',
            'label' => 'Zahidul Team',
            'friendly_name' => 'Zahidul',
            'is_active' => true,
        ]);

        $this->admin = User::create([
            'name' => 'Admin User',
            'username' => 'admin_net30',
            'email' => 'admin_net30@wincashz.com',
            'role' => 'admin',
            'password' => 'Secret123!',
            'profile_setup_completed' => true,
        ]);

        $this->moderator = User::create([
            'name' => 'Mod Zahidul',
            'username' => 'mod_1010',
            'email' => 'mod_1010@wincashz.com',
            'role' => 'moderator',
            'my_id' => '1010',
            'password' => 'Secret123!',
            'profile_setup_completed' => true,
        ]);

        $this->worker = User::create([
            'name' => 'Worker 1010',
            'username' => 'Zahidul_01_15d',
            'email' => 'worker_1010@wincashz.com',
            'role' => 'user',
            'my_id' => '1010',
            'password' => 'Secret123!',
            'profile_setup_completed' => true,
        ]);

        $this->adminToken = auth('api')->login($this->admin);
        $this->modToken = auth('api')->login($this->moderator);
        auth('api')->forgetUser();
    }

    protected function tearDown(): void
    {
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
        parent::tearDown();
    }

    public function test_retroactive_november_cycle_and_extra_earn_crud_sync_dashboard_and_payouts(): void
    {
        MyIdEarning::create([
            'my_id_code' => '1010',
            'user_id' => $this->worker->id,
            'completed_task_id' => 101,
            'provider' => 'notik',
            'offer_id' => 'NV-1',
            'offer_name' => 'Nov Offer',
            'coin_amount' => 100,
            'payout_usd' => 2.50,
            'usd_bdt_rate' => 122.00,
            'payout_bdt' => 305.00,
            'completed_at' => Carbon::parse('2026-11-15 10:00:00', 'UTC'),
        ]);

        $this->actingAs($this->moderator, 'api');
        $modPayouts = $this->withHeader('Authorization', 'Bearer ' . $this->modToken)
            ->getJson('/api/moderator/payouts');

        $modPayouts->assertOk()
            ->assertJsonPath('data.has_payment_method', false);

        $novRow = collect($modPayouts->json('data.ledger'))->firstWhere('payout_month', '2026-11');
        $this->assertNotNull($novRow);
        $this->assertEquals(2.50, $novRow['offers_usd']);
        $this->assertEquals('pending', $novRow['status']); // Dec 15 < Dec 30 (Net-30 release date for Nov)

        // 2. Admin adds Extra Earn for 2026-11 ($5.00)
        $this->actingAs($this->admin, 'api');
        $addExtra = $this->withHeader('Authorization', 'Bearer ' . $this->adminToken)
            ->postJson('/api/admin/my-id-extra-earnings', [
                'my_id_code' => '1010',
                'earning_month' => '2026-11',
                'amount_usd' => 5.00,
                'note' => 'August missed leads compensation',
            ]);

        $addExtra->assertCreated();
        $extraId = $addExtra->json('data.id');

        // Moderator Dashboard Offer Summary Table for 2026-11 must include Extra Earn row & totals
        $this->actingAs($this->moderator, 'api');
        $dashRes = $this->withHeader('Authorization', 'Bearer ' . $this->modToken)
            ->getJson('/api/moderator/dashboard?month=2026-11');

        $dashRes->assertOk()
            ->assertJsonPath('data.summary.total_usd_earn', 7.5)
            ->assertJsonPath('data.summary.extra_earn_usd', 5);

        $extraSummaryRow = collect($dashRes->json('data.offer_summary'))->firstWhere('is_extra_earn', true);
        $this->assertNotNull($extraSummaryRow);
        $this->assertEquals('Extra Earn', $extraSummaryRow['provider']);
        $this->assertEquals(5.00, $extraSummaryRow['net_usd']);

        // 3. Edit Extra Earn to $10.00 -> payout ledger updates immediately
        $this->actingAs($this->admin, 'api');
        $this->withHeader('Authorization', 'Bearer ' . $this->adminToken)
            ->patchJson("/api/admin/my-id-extra-earnings/{$extraId}", [
                'amount_usd' => 10.00,
            ])->assertOk();

        $novAfterEdit = MyIdPayout::where('my_id_code', '1010')->where('payout_month', '2026-11')->first();
        $this->assertEquals(10.00, (float) $novAfterEdit->extra_usd);
        $this->assertEquals(12.50, (float) $novAfterEdit->total_usd);

        // 4. Delete Extra Earn -> drops back to $2.50
        $this->withHeader('Authorization', 'Bearer ' . $this->adminToken)
            ->deleteJson("/api/admin/my-id-extra-earnings/{$extraId}")
            ->assertOk();

        $novAfterDelete = MyIdPayout::where('my_id_code', '1010')->where('payout_month', '2026-11')->first();
        $this->assertEquals(0.0, (float) $novAfterDelete->extra_usd);
        $this->assertEquals(2.50, (float) $novAfterDelete->total_usd);
    }

    public function test_payout_rule_sync_preserves_extra_earn_completely(): void
    {
        MyIdPayoutRule::create([
            'provider' => 'notik',
            'offer_id' => 'SYNC-1',
            'coin_amount' => 100,
            'user_payout_usd' => 1.00,
            'usd_bdt_rate' => 122.00,
            'is_active' => true,
        ]);

        MyIdEarning::create([
            'my_id_code' => '1010',
            'user_id' => $this->worker->id,
            'completed_task_id' => 201,
            'provider' => 'notik',
            'offer_id' => 'SYNC-1',
            'coin_amount' => 100,
            'payout_usd' => 15.00, // Mistaken old value
            'usd_bdt_rate' => 122.00,
            'payout_bdt' => 1830.00,
            'completed_at' => Carbon::parse('2026-11-10 10:00:00', 'UTC'),
        ]);

        MyIdExtraEarning::create([
            'my_id_code' => '1010',
            'earning_month' => '2026-11',
            'amount_usd' => 4.00,
            'usd_bdt_rate' => 122.00,
            'amount_bdt' => 488.00,
            'note' => 'Bonus',
        ]);

        PayoutRuleSyncService::syncAllCompletedOffers();

        $payout = MyIdPayout::where('my_id_code', '1010')->where('payout_month', '2026-11')->first();
        $this->assertEquals(1.00, (float) $payout->offers_usd);
        $this->assertEquals(4.00, (float) $payout->extra_usd);
        $this->assertEquals(5.00, (float) $payout->total_usd);
    }

    public function test_net60_provider_and_manual_hold_and_partial_settlement_lifecycle(): void
    {
        MyIdEarning::create([
            'my_id_code' => '1010',
            'user_id' => $this->worker->id,
            'completed_task_id' => 301,
            'provider' => 'notik',
            'offer_id' => 'N-1',
            'coin_amount' => 100,
            'payout_usd' => 10.00,
            'usd_bdt_rate' => 122.00,
            'payout_bdt' => 1220.00,
            'completed_at' => Carbon::parse('2026-11-05 10:00:00', 'UTC'),
        ]);

        MyIdEarning::create([
            'my_id_code' => '1010',
            'user_id' => $this->worker->id,
            'completed_task_id' => 302,
            'provider' => 'torox',
            'offer_id' => 'T-1',
            'coin_amount' => 200,
            'payout_usd' => 6.00,
            'usd_bdt_rate' => 122.00,
            'payout_bdt' => 732.00,
            'completed_at' => Carbon::parse('2026-11-06 10:00:00', 'UTC'),
        ]);

        // Switch Torox to Net-60 via Admin API
        $this->actingAs($this->admin, 'api');
        $this->withHeader('Authorization', 'Bearer ' . $this->adminToken)
            ->patchJson('/api/admin/provider-payout-settings/torox', [
                'payout_term_days' => 60,
            ])->assertOk();

        // Simulate Day 31 after Nov 30 (2026-12-31 UTC): Notik is payable ($10), Torox is Net-60 pending ($6)
        $day31 = Carbon::parse('2026-12-31 01:00:00', 'UTC');
        MonthlyPayoutLedgerService::syncMonthlyCycles('1010', $day31);

        $nov = MyIdPayout::where('my_id_code', '1010')->where('payout_month', '2026-11')->first();
        $this->assertEquals(16.00, (float) $nov->total_usd);
        $this->assertEquals(6.00, (float) $nov->net60_pending_usd);
        $this->assertEquals(6.00, (float) $nov->held_usd);
        $this->assertEquals(10.00, (float) $nov->payable_usd);
        $this->assertEquals('processing', $nov->status);

        // Admin settles Net-30 payable ($10) -> status becomes partially_paid because $6 Net-60 is held
        $this->withHeader('Authorization', 'Bearer ' . $this->adminToken)
            ->postJson("/api/admin/my-id-payouts/{$nov->id}/mark-paid", [
                'payment_reference' => 'BKASH-111',
            ])->assertOk();

        $nov->refresh();
        $this->assertEquals('partially_paid', $nov->status);
        $this->assertEquals(10.00, (float) $nov->paid_usd);

        // Simulate Day 61 (2027-01-30 UTC): Torox Net-60 unlocks -> $6 becomes due & status becomes processing
        $day61 = Carbon::parse('2027-01-30 01:00:00', 'UTC');
        MonthlyPayoutLedgerService::syncMonthlyCycles('1010', $day61);

        $nov->refresh();
        $this->assertEquals(0.0, (float) $nov->held_usd);
        $this->assertEquals(16.00, (float) $nov->payable_usd);
        $this->assertEquals('processing', $nov->status);

        // Admin settles remaining $6 -> status becomes completed (Paid)
        $this->withHeader('Authorization', 'Bearer ' . $this->adminToken)
            ->postJson("/api/admin/my-id-payouts/{$nov->id}/mark-paid", [
                'payment_reference' => 'BKASH-222',
            ])->assertOk();

        $nov->refresh();
        $this->assertEquals('completed', $nov->status);
        $this->assertEquals(16.00, (float) $nov->paid_usd);

        // Paid month blocks Extra Earn creation with 422
        $this->withHeader('Authorization', 'Bearer ' . $this->adminToken)
            ->postJson('/api/admin/my-id-extra-earnings', [
                'my_id_code' => '1010',
                'earning_month' => '2026-11',
                'amount_usd' => 1.00,
            ])->assertStatus(422);

        // Manual Hold test on current month
        $this->withHeader('Authorization', 'Bearer ' . $this->adminToken)
            ->patchJson('/api/admin/provider-payout-settings/notik', [
                'is_held' => true,
                'hold_reason' => 'Advertiser audit',
            ])->assertOk();

        MyIdEarning::create([
            'my_id_code' => '1010',
            'user_id' => $this->worker->id,
            'completed_task_id' => 303,
            'provider' => 'notik',
            'offer_id' => 'N-2',
            'coin_amount' => 100,
            'payout_usd' => 3.00,
            'usd_bdt_rate' => 122.00,
            'payout_bdt' => 366.00,
            'completed_at' => Carbon::now('UTC'),
        ]);

        MonthlyPayoutLedgerService::syncMonthlyCycles('1010');
        $cur = MyIdPayout::where('my_id_code', '1010')
            ->where('payout_month', Carbon::now('UTC')->format('Y-m'))
            ->first();

        $this->assertEquals(3.00, (float) $cur->held_usd);
        $this->assertEquals(0.00, (float) $cur->payable_usd);

        // Release manual hold -> payable immediately becomes $3.00
        $this->withHeader('Authorization', 'Bearer ' . $this->adminToken)
            ->patchJson('/api/admin/provider-payout-settings/notik', [
                'is_held' => false,
            ])->assertOk();

        $cur->refresh();
        $this->assertEquals(0.00, (float) $cur->held_usd);
        $this->assertEquals(3.00, (float) $cur->payable_usd);
    }

    public function test_moderator_payment_method_onboarding_and_artisan_command(): void
    {
        $this->actingAs($this->moderator, 'api');
        $this->withHeader('Authorization', 'Bearer ' . $this->modToken)
            ->getJson('/api/moderator/payment-method')
            ->assertOk()
            ->assertJsonPath('data.has_payment_method', false);

        $this->withHeader('Authorization', 'Bearer ' . $this->modToken)
            ->putJson('/api/moderator/payment-method', [
                'payment_method' => 'bkash',
                'mobile_number' => '01712345678',
            ])
            ->assertOk()
            ->assertJsonPath('data.has_payment_method', true)
            ->assertJsonPath('data.saved_payment_method', 'bkash');

        $this->artisan('payouts:sync-monthly-net30')->assertExitCode(0);
    }

    public function test_discover_providers_and_sync_succeed_when_offerwalls_has_no_slug_column(): void
    {
        Schema::dropIfExists('offerwalls');
        Schema::create('offerwalls', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        DB::table('offerwalls')->insert([
            'name' => 'Notik',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $providers = MonthlyPayoutLedgerService::discoverProviders();
        $this->assertTrue($providers->has('notik'));
        $this->assertEquals('Notik', $providers->get('notik')->provider_name);

        $sync = MonthlyPayoutLedgerService::syncMonthlyCycles();
        $this->assertGreaterThanOrEqual(1, $sync['synced_cycles']);
    }

    public function test_admin_my_ids_1000_and_1001_appear_on_leaderboards_using_payout_rules(): void
    {
        MyId::create(['my_id_code' => '1000', 'friendly_name' => 'Zahidul', 'is_active' => true]);
        MyId::create(['my_id_code' => '#1001', 'friendly_name' => 'Hasan', 'is_active' => true]);
        MyId::create(['my_id_code' => '1020', 'friendly_name' => 'RunnerUp', 'is_active' => true]);

        // Active rule for notik (100 coins) pays $5.00 USD
        MyIdPayoutRule::create([
            'provider' => 'notik',
            'offer_id' => null,
            'offer_name' => 'Rule Notik',
            'coin_amount' => 100,
            'user_payout_usd' => 5.00,
            'usd_bdt_rate' => 122.00,
            'is_active' => true,
        ]);

        $now = Carbon::now('UTC');

        // #1000 and #1001 have high raw revenue in my_id_earnings ($999 / $500)
        MyIdEarning::create([
            'my_id_code' => '1000',
            'user_id' => $this->worker->id,
            'completed_task_id' => 901,
            'provider' => 'notik',
            'coin_amount' => 100,
            'payout_usd' => 999.00,
            'usd_bdt_rate' => 122.00,
            'payout_bdt' => 121878.00,
            'completed_at' => $now,
        ]);

        MyIdEarning::create([
            'my_id_code' => '#1001',
            'user_id' => $this->worker->id,
            'completed_task_id' => 902,
            'provider' => 'notik',
            'coin_amount' => 100,
            'payout_usd' => 500.00,
            'usd_bdt_rate' => 122.00,
            'payout_bdt' => 61000.00,
            'completed_at' => $now,
        ]);

        // Regular moderators 1010 ($25) and 1020 ($10)
        MyIdEarning::create([
            'my_id_code' => '1010',
            'user_id' => $this->worker->id,
            'completed_task_id' => 903,
            'provider' => 'notik',
            'coin_amount' => 500,
            'payout_usd' => 25.00,
            'usd_bdt_rate' => 122.00,
            'payout_bdt' => 3050.00,
            'completed_at' => $now,
        ]);

        MyIdEarning::create([
            'my_id_code' => '1020',
            'user_id' => $this->worker->id,
            'completed_task_id' => 904,
            'provider' => 'notik',
            'coin_amount' => 200,
            'payout_usd' => 10.00,
            'usd_bdt_rate' => 122.00,
            'payout_bdt' => 1220.00,
            'completed_at' => $now,
        ]);

        $this->actingAs($this->moderator, 'api');
        $res = $this->withHeader('Authorization', 'Bearer ' . $this->modToken)
            ->getJson('/api/moderator/dashboard');

        $res->assertOk();

        $board = $res->json('data.team_leaderboard');
        $byCode = collect($board)->keyBy('my_id_code');

        // #1000 and #1001 appear on the leaderboard with rule-based score ($5.00), NOT $999 / $500
        $this->assertTrue($byCode->has('1000'));
        $this->assertTrue($byCode->has('#1001'));
        $this->assertEquals(5.00, $byCode['1000']['total_income_usd']);
        $this->assertEquals(610.00, $byCode['1000']['total_income_bdt']);
        $this->assertEquals(5.00, $byCode['#1001']['total_income_usd']);

        // Sequential ranks sorted cleanly: 1010 ($25) -> #1, 1020 ($10) -> #2, #1001/#1000 ($5) -> #3/#4
        $this->assertCount(4, $board);
        $this->assertEquals(1, $board[0]['rank']);
        $this->assertEquals('1010', $board[0]['my_id_code']);
        $this->assertEquals(2, $board[1]['rank']);
        $this->assertEquals('1020', $board[1]['my_id_code']);
        $this->assertEquals(3, $board[2]['rank']);
        $this->assertEquals(4, $board[3]['rank']);
        $this->assertEquals(1, $res->json('data.my_rank.rank'));
    }
}
