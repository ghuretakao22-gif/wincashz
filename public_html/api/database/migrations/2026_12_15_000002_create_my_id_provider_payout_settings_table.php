<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('my_id_provider_payout_settings')) {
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
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('my_id_provider_payout_settings');
    }
};
