<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_suspended')->default(false);
        });
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dateTime('hold_until')->nullable();
            $table->string('request_key', 36)->nullable();
            $table->char('request_hash', 64)->nullable();
            $table->unique(['tenant_id', 'customer_id', 'request_key'], 'booking_request_unique');
            $table->index(['tenant_id', 'status', 'hold_until'], 'booking_expiry_idx');
        });
        Schema::table('payments', function (Blueprint $table): void {
            $table->text('checkout_url')->nullable();
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 80);
            $table->string('subject_type', 48);
            $table->unsignedBigInteger('subject_id');
            $table->dateTime('created_at');
            $table->index(['tenant_id', 'created_at']);
        });
        Schema::create('barber_time_off', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('barber_profile_id');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->timestamps();
            $table->index(['tenant_id', 'barber_profile_id', 'starts_at'], 'time_off_lookup');
            $table->foreign(['tenant_id', 'barber_profile_id'], 'time_off_barber_fk')->references(['tenant_id', 'id'])->on('barber_profiles')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barber_time_off');
        Schema::dropIfExists('audit_logs');
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('checkout_url'));
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropUnique('booking_request_unique');
            $table->dropIndex('booking_expiry_idx');
            $table->dropColumn(['hold_until', 'request_key', 'request_hash']);
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_suspended'));
    }
};
