<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->string('payment_mode', 24)->nullable();
        });
        // Legacy pending rows without a deadline become eligible for the safe expiry job.
        DB::table('bookings')->where('status', 'pending')->whereNull('hold_until')->update(['hold_until' => now()]);
        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn('payment_mode'));
    }
};
