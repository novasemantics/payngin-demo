<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('ulid', 26)->unique();
            $table->string('gateway', 40)->index();
            $table->string('reference', 64)->index();
            $table->string('gateway_reference')->nullable();
            $table->string('transaction_id')->nullable();
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3)->default('NPR');
            $table->string('status', 32)->default('pending')->index();
            $table->string('gateway_status')->nullable();
            $table->string('failure_reason')->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
