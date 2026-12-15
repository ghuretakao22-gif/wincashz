<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('my_id_payouts')) {
            Schema::table('my_id_payouts', function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id')->nullable()->change();
                $table->string('payment_method', 50)->nullable()->change();
                $table->json('payment_details')->nullable()->change();

                if (!Schema::hasColumn('my_id_payouts', 'offers_usd')) {
                    $table->decimal('offers_usd', 14, 4)->default(0)->after('total_offers');
                }
                if (!Schema::hasColumn('my_id_payouts', 'offers_bdt')) {
                    $table->decimal('offers_bdt', 14, 4)->default(0)->after('offers_usd');
                }
                if (!Schema::hasColumn('my_id_payouts', 'extra_usd')) {
                    $table->decimal('extra_usd', 14, 4)->default(0)->after('offers_bdt');
                }
                if (!Schema::hasColumn('my_id_payouts', 'extra_bdt')) {
                    $table->decimal('extra_bdt', 14, 4)->default(0)->after('extra_usd');
                }
                if (!Schema::hasColumn('my_id_payouts', 'held_usd')) {
                    $table->decimal('held_usd', 14, 4)->default(0)->after('extra_bdt');
                }
                if (!Schema::hasColumn('my_id_payouts', 'held_bdt')) {
                    $table->decimal('held_bdt', 14, 4)->default(0)->after('held_usd');
                }
                if (!Schema::hasColumn('my_id_payouts', 'net60_pending_usd')) {
                    $table->decimal('net60_pending_usd', 14, 4)->default(0)->after('held_bdt');
                }
                if (!Schema::hasColumn('my_id_payouts', 'net60_pending_bdt')) {
                    $table->decimal('net60_pending_bdt', 14, 4)->default(0)->after('net60_pending_usd');
                }
                if (!Schema::hasColumn('my_id_payouts', 'payable_usd')) {
                    $table->decimal('payable_usd', 14, 4)->default(0)->after('net60_pending_bdt');
                }
                if (!Schema::hasColumn('my_id_payouts', 'payable_bdt')) {
                    $table->decimal('payable_bdt', 14, 4)->default(0)->after('payable_usd');
                }
                if (!Schema::hasColumn('my_id_payouts', 'paid_usd')) {
                    $table->decimal('paid_usd', 14, 4)->default(0)->after('payable_bdt');
                }
                if (!Schema::hasColumn('my_id_payouts', 'paid_bdt')) {
                    $table->decimal('paid_bdt', 14, 4)->default(0)->after('paid_usd');
                }
                if (!Schema::hasColumn('my_id_payouts', 'hold_breakdown')) {
                    $table->json('hold_breakdown')->nullable()->after('paid_bdt');
                }
                if (!Schema::hasColumn('my_id_payouts', 'period_start')) {
                    $table->date('period_start')->nullable()->after('hold_breakdown');
                }
                if (!Schema::hasColumn('my_id_payouts', 'period_end')) {
                    $table->date('period_end')->nullable()->after('period_start');
                }
                if (!Schema::hasColumn('my_id_payouts', 'net30_release_date')) {
                    $table->date('net30_release_date')->nullable()->after('period_end');
                }
                if (!Schema::hasColumn('my_id_payouts', 'net60_release_date')) {
                    $table->date('net60_release_date')->nullable()->after('net30_release_date');
                }
                if (!Schema::hasColumn('my_id_payouts', 'payment_reference')) {
                    $table->string('payment_reference', 255)->nullable()->after('admin_notes');
                }
            });
        }
    }

    public function down(): void
    {
        // Non-destructive rollback for additive columns
    }
};
