<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'canDeleteAccount' => $request->user()->hasVerifiedEmail()
                && ! $request->user()->isPlatformAdmin()
                && ! $request->user()->memberships()->exists()
                && ! \Illuminate\Support\Facades\DB::table('bookings')->where('customer_id', $request->user()->id)->whereIn('status', ['pending', 'confirmed', 'checked_in', 'in_progress'])->exists(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $actor = $request->user();
        \Illuminate\Support\Facades\DB::transaction(function () use ($actor): void {
            $user = \App\Models\User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            if ($user->isPlatformAdmin() || $user->memberships()->exists() || \Illuminate\Support\Facades\DB::table('bookings')->where('customer_id', $user->id)->whereIn('status', ['pending', 'confirmed', 'checked_in', 'in_progress'])->exists()) {
                throw ValidationException::withMessages([
                    'password' => 'Staff and accounts with active bookings require assisted deletion.',
                ]);
            }
            $user->notifications()->delete();
            $user->delete();
        }, 3);
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
