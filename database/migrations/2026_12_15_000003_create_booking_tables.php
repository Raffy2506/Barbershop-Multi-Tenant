<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('barber_profile_id');
            $table->foreignId('customer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('reference')->unique();
            $table->string('status', 24)->default('pending');
            $table->dateTime('starts_at'); // UTC
            $table->dateTime('ends_at'); // UTC
            $table->char('currency', 3)->default('IDR');
            $table->unsignedBigInteger('total_minor');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'barber_profile_id', 'starts_at'], 'booking_barber_time_idx');
            $table->index(['tenant_id', 'branch_id', 'starts_at'], 'booking_branch_time_idx');
            $table->index(['customer_id', 'starts_at']);
            $table->foreign(['tenant_id', 'branch_id', 'barber_profile_id'], 'booking_barber_branch_fk')->references(['tenant_id', 'branch_id', 'id'])->on('barber_profiles')->restrictOnDelete();
        });

        Schema::create('booking_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('service_id');
            $table->string('service_name'); // snapshot
            $table->unsignedInteger('duration_minutes');
            $table->unsignedBigInteger('price_minor');
            $table->timestamps();
            $table->unique(['tenant_id', 'booking_id', 'service_id'], 'booking_item_service_unique');
            $table->foreign(['tenant_id', 'booking_id'], 'booking_item_booking_fk')->references(['tenant_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->foreign(['tenant_id', 'service_id'], 'booking_item_service_fk')->references(['tenant_id', 'id'])->on('services')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_items');
        Schema::dropIfExists('bookings');
    }
};
