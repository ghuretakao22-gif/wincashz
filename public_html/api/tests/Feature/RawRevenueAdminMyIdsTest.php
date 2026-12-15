<?php

namespace Tests\Feature;

use App\Models\CompletedTask;
use App\Models\MyId;
use App\Models\MyIdEarning;
use App\Models\MyIdExtraEarning;
use App\Models\MyIdPayout;
use App\Models\MyIdPayoutRule;
use App\Models\User;
use App\Services\MyIdEarningService;
use App\Services\PayoutRuleSyncService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RawRevenueAdminMyIdsTest extends TestCase
{
    private User $admin;
    private User $mod1000;
    private User $mod1020;
    private User $worker1000;
    private User $worker1001;
    private User $worker1020;
    private string $adminToken;
    private string $mod1000Token;
    private string $mod1020Token;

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

        MyId::create(['my_id_code' => '1000', 'friendly_name' => 'Zahidul', 'is_active' => true]);
        MyId::create(['my_id_code' => '#1001', 'friendly_name' => 'Hasan', 'is_active' => true]);
        MyId::create(['my_id_code' => '1020', 'friendly_name' => 'TeamMod', 'is_active' => true]);

        $this->admin = User::create([
            'name' => 'Admin',
            'username' => 'admin_raw',
            'email' => 'admin_raw@wincashz.com',
            'role' => 'admin',
            'password' => 'Secret123!',
            'profile_setup_completed' => true,
        ]);

        $this->mod1000 = User::create([
            'name' => 'Zahidul Mod',
            'username' => 'mod_1000',
            'email' => 'mod_1000@wincashz.com',
            'role' => 'moderator',
            'my_id' => '1000',
            'password' => 'Secret123!',
            'profile_setup_completed' => true,
        ]);

        $this->mod1020 = User::create([
            'name' => 'Team Mod',
            'username' => 'mod_1020',
            'email' => 'mod_1020@wincashz.com',
            'role' => 'moderator',
            'my_id' => '1020',
            'password' => 'Secret123!',
            'profile_setup_completed' => true,
        ]);

        $this->worker1000 = User::create([
            'name' => 'W1000',
            'username' => 'Zahidul_01_15d',
            'email' => 'w1000@wincashz.com',
            'role' => 'user',
            'my_id' => '1000',
            'password' => 'Secret123!',
            'profile_setup_completed' => true,
        ]);

        $this->worker1001 = User::create([
            'name' => 'W1001',
            'username' => 'Hasan_01_15d',
            'email' => 'w1001@wincashz.com',
            'role' => 'user',
            'my_id' => '#1001',
            'password' => 'Secret123!',
            'profile_setup_completed' => true,
        ]);

        $this->worker1020 = User::create([
            'name' => 'W1020',
            'username' => 'Team_01_15d',
            'email' => 'w1020@wincashz.com',
            'role' => 'user',
            'my_id' => '1020',
            'password' => 'Secret123!',
            'profile_setup_completed' => true,
        ]);

        $this->adminToken = auth('api')->login($this->admin);
        $this->mod1000Token = auth('api')->login($this->mod1000);
        $this->mod1020Token = auth('api')->login($this->mod1020);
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

    public function test_1000_and_1001_receive_raw_provider_revenue_while_regular_mods_follow_rules(): void
    {
        $rule = MyIdPayoutRule::create([
            'provider' => 'notik',
            'offer_id' => 'OFF-1',
            'coin_amount' => 500,
            'user_payout_usd' => 0.15,
            'usd_bdt_rate' => 122.00,
            'is_active' => true,
        ]);

        $task1000 = CompletedTask::create([
            'offer_wall_name' => 'notik',
            'user_id' => $this->worker1000->id,
            'user_name' => $this->worker1000->username,
            'transaction_id' => 'TX-R1',
            'offer_name' => 'Big Survey',
            'offer_id' => 'OFF-1',
            'revenue' => 2.75,
            'currency_reward' => 500,
        ]);

        $task1001 = CompletedTask::create([
            'offer_wall_name' => 'notik',
            'user_id' => $this->worker1001->id,
            'user_name' => $this->worker1001->username,
            'transaction_id' => 'TX-R2',
            'offer_name' => 'Big Survey',
            'offer_id' => 'OFF-1',
            'revenue' => 3.40,
            'currency_reward' => 500,
        ]);

        $task1020 = CompletedTask::create([
            'offer_wall_name' => 'notik',
            'user_id' => $this->worker1020->id,
            'user_name' => $this->worker1020->username,
            'transaction_id' => 'TX-R3',
            'offer_name' => 'Big Survey',
            'offer_id' => 'OFF-1',
            'revenue' => 2.75,
            'currency_reward' => 500,
        ]);

        $res1000 = MyIdEarningService::recordTaskEarning($task1000);
        $res1001 = MyIdEarningService::recordTaskEarning($task1001);
        $res1020 = MyIdEarningService::recordTaskEarning($task1020);

        $this->assertEquals('RAW_REVENUE_RECORDED', $res1000['status']);
        $this->assertEquals(2.75, $res1000['payout_usd']);
        $this->assertEquals(round(2.75 * 122.00, 2), $res1000['payout_bdt']);
        $this->assertEquals(500.0, (float) $res1000['earning']->coin_amount);

        $this->assertEquals('RAW_REVENUE_RECORDED', $res1001['status']);
        $this->assertEquals(3.40, $res1001['payout_usd']);

        $this->assertEquals('RECORDED', $res1020['status']);
        $this->assertEquals(0.15, $res1020['payout_usd']);

        // While rule is $0.15: leaderboard shows rule-based $0.15 for #1000 and #1001 (NOT $2.75 / $3.40)
        $this->actingAs($this->mod1020, 'api');
        $lbWhileRuleActive = $this->withHeader('Authorization', 'Bearer ' . $this->mod1020Token)
            ->getJson('/api/moderator/dashboard')
            ->assertOk();
        $boardByCode = collect($lbWhileRuleActive->json('data.team_leaderboard'))->keyBy('my_id_code');
        $this->assertEquals(0.15, $boardByCode['1000']['total_income_usd']);
        $this->assertEquals(0.15, $boardByCode['#1001']['total_income_usd']);
        $this->assertEquals(0.15, $boardByCode['1020']['total_income_usd']);

        // Set rule to 0 -> 1020 drops to 0 (and leaderboard shows 0.00 for all), while 1000 & 1001 own earnings stay at raw revenue
        $this->actingAs($this->admin, 'api');
        $this->withHeader('Authorization', 'Bearer ' . $this->adminToken)
            ->patchJson("/api/admin/my-id-payout-rules/{$rule->id}", ['user_payout_usd' => 0])
            ->assertOk();

        $this->assertEquals(2.75, (float) $res1000['earning']->fresh()->payout_usd);
        $this->assertEquals(3.40, (float) $res1001['earning']->fresh()->payout_usd);
        $this->assertEquals(0.0, (float) $res1020['earning']->fresh()->payout_usd);

        // #1000 own panel dashboard still shows raw $2.75 even though leaderboard shows $0.00
        $this->actingAs($this->mod1000, 'api');
        $ownDash1000 = $this->withHeader('Authorization', 'Bearer ' . $this->mod1000Token)
            ->getJson('/api/moderator/dashboard')
            ->assertOk();
        $this->assertEquals(2.75, $ownDash1000->json('data.summary.total_usd_earn'));
        $zeroBoardByCode = collect($ownDash1000->json('data.team_leaderboard'))->keyBy('my_id_code');
        $this->assertEquals(0.0, $zeroBoardByCode['1000']['total_income_usd']);

        // Rule completion count excludes #1000 and #1001 (only 1020 counted = 1)
        $this->actingAs($this->admin, 'api');
        $rulesRes = $this->withHeader('Authorization', 'Bearer ' . $this->adminToken)
            ->getJson('/api/admin/my-id-payout-rules');
        $rulesRes->assertOk();
        $this->assertEquals(1, $rulesRes->json('data.0.total_count'));
    }

    public function test_retroactive_sync_and_chargeback_safety_and_moderator_privacy(): void
    {
        $novDate = Carbon::parse('2026-11-12 10:00:00', 'UTC');

        $novTask = CompletedTask::create([
            'offer_wall_name' => 'notik',
            'user_id' => $this->worker1000->id,
            'user_name' => $this->worker1000->username,
            'transaction_id' => 'TX-NOV-1000',
            'offer_name' => 'Nov Raw',
            'offer_id' => 'NOV-1',
            'revenue' => 4.50,
            'currency_reward' => 100,
            'created_at' => $novDate,
            'updated_at' => $novDate,
        ]);

        // Historical earning was previously stored at rule rate ($0.10)
        $novEarning = MyIdEarning::create([
            'my_id_code' => '1000',
            'user_id' => $this->worker1000->id,
            'completed_task_id' => $novTask->id,
            'provider' => 'notik',
            'offer_id' => 'NOV-1',
            'offer_name' => 'Nov Raw',
            'coin_amount' => 100,
            'payout_usd' => 0.10,
            'usd_bdt_rate' => 122.00,
            'payout_bdt' => 12.20,
            'completed_at' => $novDate,
        ]);

        // Extra Earn on 2026-11 must also be preserved
        MyIdExtraEarning::create([
            'my_id_code' => '1000',
            'earning_month' => '2026-11',
            'amount_usd' => 1.50,
            'usd_bdt_rate' => 122.00,
            'amount_bdt' => 183.00,
            'note' => 'Nov Bonus',
        ]);

        // Run retroactive sync
        $this->artisan('payouts:sync-rules')->assertExitCode(0);

        $novEarning->refresh();
        $this->assertEquals(4.50, (float) $novEarning->payout_usd);
        $this->assertEquals(round(4.50 * 122.00, 2), (float) $novEarning->payout_bdt);

        $novPayout = MyIdPayout::where('my_id_code', '1000')->where('payout_month', '2026-11')->first();
        $this->assertEquals(4.50, (float) $novPayout->offers_usd);
        $this->assertEquals(1.50, (float) $novPayout->extra_usd);
        $this->assertEquals(6.00, (float) $novPayout->total_usd);

        // #1000 sees their own raw revenue on Moderator Dashboard
        $this->actingAs($this->mod1000, 'api');
        $dash1000 = $this->withHeader('Authorization', 'Bearer ' . $this->mod1000Token)
            ->getJson('/api/moderator/dashboard?month=2026-11');
        $dash1000->assertOk()
            ->assertJsonPath('data.summary.total_usd_earn', 6);

        // Regular moderator #1020 cannot see #1000's private earnings on dashboard or raw revenue on leaderboard
        $this->actingAs($this->mod1020, 'api');
        $dash1020 = $this->withHeader('Authorization', 'Bearer ' . $this->mod1020Token)
            ->getJson('/api/moderator/dashboard?month=2026-11');
        $dash1020->assertOk()
            ->assertJsonPath('data.summary.total_usd_earn', 0);
        $lb1000 = collect($dash1020->json('data.team_leaderboard'))->firstWhere('my_id_code', '1000');
        $this->assertTrue($lb1000 === null || (float) $lb1000['total_income_usd'] === 0.0);

        // Chargeback / deleted CompletedTask safety -> sets to 0.00 without exception
        $novTask->delete();
        PayoutRuleSyncService::syncAllCompletedOffers();
        $this->assertEquals(0.0, (float) $novEarning->fresh()->payout_usd);
    }
}
