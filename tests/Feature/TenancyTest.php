<?php

use App\Enums\PlatformRole;
use App\Models\BarberProfile;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->seed(DemoSeeder::class);
});

test('demo data can be seeded repeatedly without duplicates', function () {
    $this->seed(DemoSeeder::class);
    $this->assertDatabaseCount('tenants', 2);
    $this->assertDatabaseCount('users', 6);
    $this->assertDatabaseCount('tenant_memberships', 4);
    $this->assertDatabaseCount('branches', 4);
    $this->assertDatabaseCount('services', 6);
    $this->assertDatabaseCount('barber_profiles', 2);
    $this->assertDatabaseCount('bookings', 2);
    $this->assertDatabaseCount('payments', 2);
});

test('tenant data fails closed without a context and remains isolated within one', function () {
    $north = Tenant::where('slug', 'north')->firstOrFail();
    $south = Tenant::where('slug', 'south')->firstOrFail();
    $context = app(TenantContext::class);
    expect(Service::count())->toBe(0);
    $northService = $context->run($north, fn () => Service::firstOrFail());
    $context->run($south, function () use ($northService) {
        expect(Service::count())->toBe(3);
        expect(Service::find($northService->id))->toBeNull();
        expect(fn () => $northService->update(['name' => 'Cross tenant']))->toThrow(LogicException::class);
    });
    expect($context->current())->toBeNull();
    expect(fn () => Service::create(['slug' => 'bad']))->toThrow(LogicException::class);
});

test('context is restored after exceptions', function () {
    $north = Tenant::where('slug', 'north')->firstOrFail();
    $context = app(TenantContext::class);
    expect(fn () => $context->run($north, fn () => throw new RuntimeException('test')))->toThrow(RuntimeException::class);
    expect($context->current())->toBeNull();
});

test('composite foreign key rejects a booking referencing another tenant barber', function () {
    $north = Tenant::where('slug', 'north')->firstOrFail();
    $south = Tenant::where('slug', 'south')->firstOrFail();
    $context = app(TenantContext::class);
    $barber = $context->run($south, fn () => BarberProfile::firstOrFail());
    $context->run($north, function () use ($barber) {
        $branch = Branch::firstOrFail();
        expect(fn () => Booking::create([
            'branch_id' => $branch->id, 'barber_profile_id' => $barber->id,
            'reference' => '30000000-0000-4000-8000-000000000001',
            'starts_at' => now(), 'ends_at' => now()->addHour(), 'total_minor' => 75000,
        ]))->toThrow(QueryException::class);
    });
});

test('staff can resolve only their own tenant and admin can resolve either', function () {
    Route::middleware(['web', 'auth', 'tenant'])->get('/_test/tenants/{tenantSlug}/branches/{branch}', function (string $tenantSlug, Branch $branch) {
        return response()->json(['id' => $branch->id]);
    });
    $north = Tenant::where('slug', 'north')->firstOrFail();
    $south = Tenant::where('slug', 'south')->firstOrFail();
    $context = app(TenantContext::class);
    $northBranch = $context->run($north, fn () => Branch::firstOrFail());
    $southBranch = $context->run($south, fn () => Branch::firstOrFail());
    $partner = User::where('email', 'partner.north@cutlane.test')->firstOrFail();
    $this->actingAs($partner)->getJson('/_test/tenants/north/branches/'.$northBranch->id)->assertOk();
    $this->actingAs($partner)->getJson('/_test/tenants/south/branches/'.$southBranch->id)->assertForbidden();
    $this->actingAs($partner)->getJson('/_test/tenants/north/branches/'.$southBranch->id)->assertNotFound();
    $admin = User::where('email', 'admin@cutlane.test')->firstOrFail();
    expect($admin->platform_role)->toBe(PlatformRole::Admin);
    $this->actingAs($admin)->getJson('/_test/tenants/south/branches/'.$southBranch->id)->assertOk();
});

test('platform role is not mass assignable and customers cannot access staff tenant routes', function () {
    $user = User::factory()->create();
    $user->fill(['platform_role' => 'admin'])->save();
    expect($user->refresh()->platform_role)->toBe(PlatformRole::Customer);
    Route::middleware(['web', 'auth', 'tenant'])->get('/_test/tenants/{tenantSlug}', fn () => response()->json([]));
    $this->actingAs($user)->getJson('/_test/tenants/north')->assertForbidden();
});

test('membership lookup is tenant scoped except the explicit user identity relation', function () {
    $north = Tenant::where('slug', 'north')->firstOrFail();
    expect(\App\Models\TenantMembership::count())->toBe(0);
    $partner = User::where('email', 'partner.north@cutlane.test')->firstOrFail();
    expect($partner->memberships()->count())->toBe(1);
    app(TenantContext::class)->run($north, function () {
        expect(\App\Models\TenantMembership::count())->toBe(2);
    });
});
