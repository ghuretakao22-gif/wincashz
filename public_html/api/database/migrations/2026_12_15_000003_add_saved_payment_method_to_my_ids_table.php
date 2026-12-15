<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('my_ids')) {
            Schema::table('my_ids', function (Blueprint $table): void {
                if (!Schema::hasColumn('my_ids', 'saved_payment_method')) {
                    $table->string('saved_payment_method', 50)->nullable()->after('is_active');
                }
                if (!Schema::hasColumn('my_ids', 'saved_payment_details')) {
                    $table->json('saved_payment_details')->nullable()->after('saved_payment_method');
                }
                if (!Schema::hasColumn('my_ids', 'payment_method_updated_at')) {
                    $table->timestamp('payment_method_updated_at')->nullable()->after('saved_payment_details');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('my_ids')) {
            Schema::table('my_ids', function (Blueprint $table): void {
                $cols = array_filter([
                    Schema::hasColumn('my_ids', 'saved_payment_method') ? 'saved_payment_method' : null,
                    Schema::hasColumn('my_ids', 'saved_payment_details') ? 'saved_payment_details' : null,
                    Schema::hasColumn('my_ids', 'payment_method_updated_at') ? 'payment_method_updated_at' : null,
                ]);
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
