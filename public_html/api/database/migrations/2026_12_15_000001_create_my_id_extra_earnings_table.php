<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('my_id_extra_earnings')) {
            Schema::create('my_id_extra_earnings', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('my_id_id')->nullable()->index();
                $table->string('my_id_code', 50)->index();
                $table->string('earning_month', 7)->index(); // YYYY-MM
                $table->decimal('amount_usd', 14, 4)->default(0);
                $table->decimal('usd_bdt_rate', 10, 2)->default(122.00);
                $table->decimal('amount_bdt', 14, 4)->default(0);
                $table->string('note', 500)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('my_id_extra_earnings');
    }
};
