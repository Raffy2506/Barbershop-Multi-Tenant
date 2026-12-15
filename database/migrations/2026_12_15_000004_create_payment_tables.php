<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->uuid('reference')->unique();
            $table->string('provider', 32);
            $table->string('provider_reference', 191)->nullable();
            $table->string('status', 24)->default('pending');
            $table->char('currency', 3)->default('IDR');
            $table->unsignedBigInteger('amount_minor');
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['provider', 'provider_reference'], 'payment_provider_reference_unique');
            $table->index(['tenant_id', 'booking_id', 'status']);
            $table->foreign(['tenant_id', 'booking_id'], 'payment_booking_fk')->references(['tenant_id', 'id'])->on('bookings')->restrictOnDelete();
        });

        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('payment_id');
            $table->string('provider', 32);
            $table->string('event_key', 191); // normalized provider event ID / deterministic digest
            $table->string('status', 24)->default('received');
            $table->dateTime('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'event_key'], 'webhook_event_unique');
            $table->foreign(['tenant_id', 'payment_id'], 'webhook_payment_fk')->references(['tenant_id', 'id'])->on('payments')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_events');
        Schema::dropIfExists('payments');
    }
};
