<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('slug', 100);
            $table->text('description')->nullable();
            $table->unsignedInteger('duration_minutes');
            $table->unsignedBigInteger('price_minor');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'slug']);
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('barber_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('membership_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('display_name');
            $table->text('bio')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'membership_id', 'branch_id'], 'barber_membership_branch_unique');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'branch_id', 'id']);
            $table->foreign(['tenant_id', 'membership_id'], 'barber_member_fk')->references(['tenant_id', 'id'])->on('tenant_memberships')->restrictOnDelete();
            $table->foreign(['tenant_id', 'branch_id'], 'barber_branch_fk')->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
        });

        Schema::create('barber_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('barber_profile_id');
            $table->unsignedBigInteger('service_id');
            $table->timestamps();
            $table->unique(['tenant_id', 'barber_profile_id', 'service_id'], 'barber_service_unique');
            $table->foreign(['tenant_id', 'barber_profile_id'], 'barber_service_barber_fk')->references(['tenant_id', 'id'])->on('barber_profiles')->restrictOnDelete();
            $table->foreign(['tenant_id', 'service_id'], 'barber_service_service_fk')->references(['tenant_id', 'id'])->on('services')->restrictOnDelete();
        });

        Schema::create('barber_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('barber_profile_id');
            $table->unsignedTinyInteger('weekday'); // ISO 1=Monday, 7=Sunday; branch local time.
            $table->time('starts_at');
            $table->time('ends_at');
            $table->timestamps();
            $table->unique(['tenant_id', 'barber_profile_id', 'weekday', 'starts_at'], 'barber_schedule_unique');
            $table->foreign(['tenant_id', 'barber_profile_id'], 'barber_schedule_barber_fk')->references(['tenant_id', 'id'])->on('barber_profiles')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barber_schedules');
        Schema::dropIfExists('barber_services');
        Schema::dropIfExists('barber_profiles');
        Schema::dropIfExists('services');
    }
};
