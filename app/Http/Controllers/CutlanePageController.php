<?php

namespace App\Http\Controllers;

use App\Models\BarberProfile;
use App\Models\Booking;
use App\Models\User;
use App\Tenancy\TenantAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CutlanePageController
{
    public function workspace(Request $request, TenantContext $context, TenantAccess $access): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $access->eligible($user), 403);
        $area = $request->route('area', 'customer');
        $section = $request->route('section', 'overview');
        $slug = $request->route('tenantSlug');
        $tenant = $context->current();
        $barberIds = [];
        if ($area === 'admin') {
            abort_unless($user->isPlatformAdmin(), 403);
        } elseif ($area === 'partner' || $area === 'barber') {
            abort_unless($tenant !== null, 404);
            if ($area === 'partner') {
                abort_unless($access->manage($user, $tenant), 403);
            } else {
                $member = $access->member($user, $tenant);
                abort_unless($member?->role->value === 'barber', 403);
                $barberIds = BarberProfile::query()->where('membership_id', $member->id)->pluck('id')->all();
            }
        } elseif ($area === 'customer') {
            abort_unless($access->customer($user), 403);
        }

        if ($section === 'detail') {
            abort_unless($tenant !== null, 404);
            $booking = Booking::query()->where('reference', $request->route('reference'))->firstOrFail();
            if ($area === 'customer') {
                abort_unless((int) $booking->customer_id === (int) $user->id, 404);
            } elseif ($area === 'barber') {
                abort_unless(in_array((int) $booking->barber_profile_id, array_map('intval', $barberIds), true), 404);
            }
        }

        return Inertia::render('cutlane/Workspace', [
            'area' => $area,
            'section' => $section,
            'tenant' => $tenant?->only(['slug', 'name']),
            'tenantSlug' => $slug,
            'reference' => $request->route('reference'),
            'barberIds' => $barberIds,
            'qrisEnabled' => \App\Services\Payments\DokuQris::ready(),
            'payAtVenue' => (bool) config('cutlane.pay_at_venue'),
        ]);
    }
}
