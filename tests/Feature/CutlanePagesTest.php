<?php

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(DemoSeeder::class);
});

test('public catalog pages and named routes are available', function () {
    $this->get(route('home'))->assertOk();
    $this->get(route('cutlane.explore'))->assertInertia(fn (Assert $page) => $page->component('cutlane/Explore'));
    $this->get(route('cutlane.shop', ['tenantSlug' => 'north']))->assertInertia(fn (Assert $page) => $page->component('cutlane/Shop')->where('slug', 'north'));
    $this->get('/customer')->assertRedirect(route('login'));
});

test('customer cannot enter operational pages and can open their booking', function () {
    $customer = User::where('email', 'customer@cutlane.test')->firstOrFail();
    $this->actingAs($customer)->get('/customer')->assertInertia(fn (Assert $page) => $page->component('cutlane/Workspace')->where('area', 'customer'));
    $this->get('/admin')->assertForbidden();
    $this->get('/partner/north')->assertForbidden();
    $this->get('/barber/north')->assertForbidden();
    $this->get('/customer/reservations/north/10000000-0000-4000-8000-000000000001')->assertOk();
});

test('partner and barber have separate tenant page permissions', function () {
    $partner = User::where('email', 'partner.north@cutlane.test')->firstOrFail();
    $this->actingAs($partner)->get('/partner/north/services')->assertInertia(fn (Assert $page) => $page->component('cutlane/Workspace')->where('area', 'partner')->where('section', 'services'));
    $this->get('/partner/south')->assertForbidden();
    $this->get('/barber/north')->assertForbidden();
    $this->get('/customer/reservations/north/10000000-0000-4000-8000-000000000001')->assertNotFound();
    $barber = User::where('email', 'barber.north@cutlane.test')->firstOrFail();
    $this->actingAs($barber)->get('/barber/north/bookings')->assertInertia(fn (Assert $page) => $page->component('cutlane/Workspace')->where('area', 'barber')->has('barberIds', 1));
    $this->get('/partner/north/services')->assertForbidden();
    $this->get('/barber/south')->assertForbidden();
});

test('platform admin can enter admin and manage tenant workspace but cannot book', function () {
    $admin = User::where('email', 'admin@cutlane.test')->firstOrFail();
    $this->actingAs($admin)->get('/admin')->assertOk();
    $this->get('/partner/north')->assertOk();
    $this->get('/customer/book/north')->assertForbidden();
});
