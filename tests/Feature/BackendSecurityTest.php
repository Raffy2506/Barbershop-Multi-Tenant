<?php

use App\Models\BarberProfile;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(DemoSeeder::class);
    Http::preventStrayRequests();
});

function cutlaneActor(string $name): User
{
    return User::query()->where('email', $name.'@cutlane.test')->firstOrFail();
}

function cutlanePayload(string $slug = 'north', int $hour = 15): array
{
    $tenant = Tenant::query()->where('slug', $slug)->firstOrFail();
    return app(TenantContext::class)->run($tenant, fn () => [
        'request_key' => (string) Str::uuid(),
        'barber_id' => BarberProfile::query()->firstOrFail()->id,
        'service_ids' => [Service::query()->where('slug', 'haircut')->firstOrFail()->id],
        'starts_at' => now('Asia/Jakarta')->next('Monday')->setTime($hour, 0)->format('Y-m-d\TH:i:sP'),
    ]);
}

test('server computes price and rejects privileged booking fields', function () {
    $payload = cutlanePayload();
    $this->actingAs(cutlaneActor('customer'))->postJson('/backend/tenants/north/bookings', [...$payload, 'total_minor' => 1, 'status' => 'confirmed'])->assertUnprocessable();
    $this->postJson('/backend/tenants/north/bookings', $payload)->assertCreated()->assertJsonPath('data.total_minor', 75000)->assertJsonPath('data.status', 'pending');
});

test('booking requests are idempotent and overlapping requests fail', function () {
    $payload = cutlanePayload();
    $this->actingAs(cutlaneActor('customer'))->postJson('/backend/tenants/north/bookings', $payload)->assertCreated();
    $this->postJson('/backend/tenants/north/bookings', $payload)->assertOk();
    $this->postJson('/backend/tenants/north/bookings', [...$payload, 'notes' => 'changed'])->assertConflict();
    $this->postJson('/backend/tenants/north/bookings', [...$payload, 'request_key' => (string) Str::uuid()])->assertConflict();
    $this->assertDatabaseCount('bookings', 3);
});

test('another customer cannot read or operate a booking even with its UUID', function () {
    $reference = '10000000-0000-4000-8000-000000000001';
    $other = User::factory()->create();
    $this->actingAs($other)->getJson('/backend/tenants/north/bookings/'.$reference)->assertNotFound();
    $this->patchJson('/backend/tenants/north/bookings/'.$reference.'/status', ['status' => 'cancelled'])->assertForbidden();
    $this->actingAs(cutlaneActor('partner.south'))->getJson('/backend/tenants/north/bookings/'.$reference)->assertNotFound();
});

test('partner and barber cannot create privileged tenant membership or alter foreign catalog', function () {
    $data = ['name' => 'Malicious', 'slug' => 'malicious', 'duration_minutes' => 30, 'price_minor' => 10000];
    $this->actingAs(cutlaneActor('partner.north'))->postJson('/backend/tenants/south/services', $data)->assertForbidden();
    $this->actingAs(cutlaneActor('barber.north'))->postJson('/backend/tenants/north/services', $data)->assertForbidden();
    $this->actingAs(cutlaneActor('partner.north'))->postJson('/backend/tenants/north/invitations', ['email' => 'example@cutlane.test', 'role' => 'partner'])->assertUnprocessable();
    $this->postJson('/backend/tenants', ['name' => 'bad', 'slug' => 'bad', 'partner_email' => 'example@cutlane.test'])->assertForbidden();
});

test('invitation can be accepted only by the verified matching identity', function () {
    $invitee = User::factory()->create();
    $invite = $this->actingAs(cutlaneActor('partner.north'))->postJson('/backend/tenants/north/invitations', ['email' => $invitee->email])->assertCreated()->json('data.reference');
    $this->actingAs(cutlaneActor('customer'))->postJson('/backend/invitations/'.$invite.'/accept')->assertNotFound();
    $this->actingAs($invitee)->postJson('/backend/invitations/'.$invite.'/accept')->assertOk();
    $this->postJson('/backend/invitations/'.$invite.'/accept')->assertOk();
    expect($invitee->memberships()->count())->toBe(1);
});

test('client cannot confirm payment by changing booking status', function () {
    $reference = '10000000-0000-4000-8000-000000000001';
    $this->actingAs(cutlaneActor('customer'))->patchJson('/backend/tenants/north/bookings/'.$reference.'/status', ['status' => 'confirmed'])->assertUnprocessable();
    $this->actingAs(cutlaneActor('partner.north'))->patchJson('/backend/tenants/north/bookings/'.$reference.'/status', ['status' => 'completed'])->assertConflict();
});

test('suspended identity is rejected even with an existing session', function () {
    $actor = cutlaneActor('customer');
    $actor->is_suspended = true;
    $actor->save();
    $this->actingAs($actor)->getJson('/backend/tenants/north/bookings')->assertForbidden();
});

test('deferred gateway is not exposed', function () {
    $this->postJson('/api/webhooks/doku', [])->assertNotFound();
    $this->actingAs(cutlaneActor('customer'))->postJson('/backend/tenants/north/bookings/10000000-0000-4000-8000-000000000001/checkout')->assertNotFound();
});

test('venue confirmation is authorized and never marks money paid', function () {
    config(['cutlane.pay_at_venue' => true]);
    $reference = $this->actingAs(cutlaneActor('customer'))->postJson('/backend/tenants/north/bookings', cutlanePayload())->assertCreated()->json('data.reference');
    $path = '/backend/tenants/north/bookings/'.$reference.'/confirm-at-venue';
    $this->postJson($path)->assertForbidden();
    $this->actingAs(cutlaneActor('partner.south'))->postJson($path)->assertForbidden();
    $this->actingAs(cutlaneActor('partner.north'))->postJson($path)->assertOk()->assertJsonPath('data.payment_mode', 'at_venue')->assertJsonPath('data.status', 'confirmed');
    $this->postJson($path)->assertOk();
    expect(DB::table('payments')->where('status', 'paid')->count())->toBe(0);
    expect(DB::table('audit_logs')->where('action', 'booking.confirmed_at_venue')->count())->toBe(1);
});

test('reschedule rejects collision and preserves original quote', function () {
    $payload = cutlanePayload();
    $reference = $this->actingAs(cutlaneActor('customer'))->postJson('/backend/tenants/north/bookings', $payload)->assertCreated()->json('data.reference');
    $path = '/backend/tenants/north/bookings/'.$reference.'/reschedule';
    $this->patchJson($path, ['starts_at' => cutlanePayload('north', 11)['starts_at']])->assertConflict();
    $this->patchJson($path, ['starts_at' => cutlanePayload('north', 16)['starts_at']])->assertOk()->assertJsonPath('data.total_minor', 75000);
    $this->actingAs(User::factory()->create())->patchJson($path, ['starts_at' => $payload['starts_at']])->assertNotFound();
});

test('availability returns only free slots and quote', function () {
    $payload = cutlanePayload();
    $query = http_build_query(['date' => substr($payload['starts_at'], 0, 10), 'service_ids' => $payload['service_ids']]);
    $path = '/backend/tenants/north/barbers/'.$payload['barber_id'].'/availability?'.$query;
    $slot = \Carbon\CarbonImmutable::parse($payload['starts_at'])->utc()->toIso8601String();
    $response = $this->actingAs(cutlaneActor('customer'))->getJson($path)->assertOk()->assertJsonPath('total_minor', 75000)->json('slots');
    expect($response)->toContain($slot);
    $this->postJson('/backend/tenants/north/bookings', $payload)->assertCreated();
    expect($this->getJson($path)->assertOk()->json('slots'))->not->toContain($slot);
});

test('notification ownership is enforced', function () {
    $this->actingAs(cutlaneActor('customer'))->postJson('/backend/tenants/north/bookings', cutlanePayload())->assertCreated();
    $id = $this->getJson('/backend/notifications')->assertOk()->json('data.0.id');
    $this->actingAs(User::factory()->create())->patchJson('/backend/notifications/'.$id.'/read')->assertNotFound();
    $this->actingAs(cutlaneActor('customer'))->patchJson('/backend/notifications/'.$id.'/read')->assertOk();
});

test('tenant resource edits reject cross tenant and prevent orphaned reservations', function () {
    $branch = DB::table('branches')->where('tenant_id', Tenant::query()->where('slug', 'north')->value('id'))->where('slug', 'main')->value('id');
    $this->actingAs(cutlaneActor('partner.south'))->patchJson('/backend/tenants/south/branches/'.$branch, ['name' => 'Bad'])->assertNotFound();
    $this->actingAs(cutlaneActor('partner.north'))->patchJson('/backend/tenants/north/branches/'.$branch, ['is_active' => false])->assertConflict();
    $this->actingAs(cutlaneActor('barber.north'))->patchJson('/backend/tenants/north/branches/'.$branch, ['name' => 'Bad'])->assertForbidden();
});

test('administrative suspension is role restricted and rejects open bookings', function () {
    $this->actingAs(cutlaneActor('partner.north'))->patchJson('/backend/admin/tenants/north/status', ['status' => 'suspended'])->assertForbidden();
    $this->actingAs(cutlaneActor('admin'))->patchJson('/backend/admin/tenants/north/status', ['status' => 'suspended'])->assertConflict();
    $this->patchJson('/backend/admin/users/'.cutlaneActor('customer')->id.'/status', ['is_suspended' => true])->assertConflict();
    $other = User::factory()->create();
    $this->patchJson('/backend/admin/users/'.$other->id.'/status', ['is_suspended' => true])->assertOk();
    $this->actingAs($other->fresh())->getJson('/backend/me')->assertForbidden();
});

test('expired holds cannot be confirmed and are released by scheduler', function () {
    $reference = $this->actingAs(cutlaneActor('customer'))->postJson('/backend/tenants/north/bookings', cutlanePayload())->assertCreated()->json('data.reference');
    DB::table('bookings')->where('reference', $reference)->update(['hold_until' => now()->subMinute()]);
    $this->actingAs(cutlaneActor('partner.north'))->postJson('/backend/tenants/north/bookings/'.$reference.'/confirm-at-venue')->assertConflict();
    app(\App\Actions\Booking\ExpireBookings::class)->handle();
    expect(DB::table('bookings')->where('reference', $reference)->value('status'))->toBe('expired');
});

test('confirmed venue booking can complete only through valid transitions by staff', function () {
    $payload = cutlanePayload();
    $reference = $this->actingAs(cutlaneActor('customer'))->postJson('/backend/tenants/north/bookings', $payload)->assertCreated()->json('data.reference');
    $path = '/backend/tenants/north/bookings/'.$reference;
    $this->actingAs(cutlaneActor('partner.north'))->postJson($path.'/confirm-at-venue')->assertOk();
    $this->actingAs(cutlaneActor('barber.north'))->patchJson($path.'/status', ['status' => 'completed'])->assertConflict();
    $this->travelTo(\Carbon\CarbonImmutable::parse($payload['starts_at'])->utc());
    $this->patchJson($path.'/status', ['status' => 'checked_in'])->assertOk();
    $this->patchJson($path.'/status', ['status' => 'in_progress'])->assertOk();
    $this->patchJson($path.'/status', ['status' => 'completed'])->assertOk();
    $this->travelBack();
});
