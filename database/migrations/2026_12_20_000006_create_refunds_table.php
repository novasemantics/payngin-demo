<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->string('ulid', 26)->unique();
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3)->default('NPR');
            $table->string('status', 32)->default('completed')->index();
            $table->string('reason')->nullable();
            $table->string('transaction_id')->nullable();
            $table->string('gateway_status')->nullable();
            $table->string('failure_reason')->nullable();
            $table->json('raw')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};
