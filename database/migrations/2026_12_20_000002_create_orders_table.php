<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_number', 32)->unique();
            $table->string('customer_name', 120);
            $table->string('customer_email')->nullable();
            $table->string('customer_phone', 40)->nullable();
            $table->unsignedBigInteger('total');
            $table->string('currency', 3)->default('NPR');
            $table->string('status', 32)->default('pending')->index();
            $table->timestamp('paid_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
