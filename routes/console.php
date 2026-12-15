<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


Artisan::command('cutlane:expire-bookings', function () {
    $this->info('Expired: '.app(\App\Actions\Booking\ExpireBookings::class)->handle());
});
\Illuminate\Support\Facades\Schedule::command('cutlane:expire-bookings')->everyMinute()->withoutOverlapping();

Artisan::command('cutlane:bootstrap-admin {email}', function () {
    if (! $this->confirm('Promote this verified account to platform administrator?')) {
        return 1;
    }
    \Illuminate\Support\Facades\DB::transaction(function (): void {
        $user = \App\Models\User::query()->where('email', \Illuminate\Support\Str::lower((string) $this->argument('email')))->lockForUpdate()->firstOrFail();
        if (! $user->hasVerifiedEmail() || $user->is_suspended || $user->memberships()->exists() || \Illuminate\Support\Facades\DB::table('bookings')->where('customer_id', $user->id)->exists()) {
            throw new \RuntimeException('Use a dedicated, verified, active account with no memberships or bookings.');
        }
        if (! $user->isPlatformAdmin()) {
            $user->platform_role = \App\Enums\PlatformRole::Admin;
            $user->setRememberToken(\Illuminate\Support\Str::random(60));
            $user->save();
            if (config('session.driver') === 'database') {
                \Illuminate\Support\Facades\DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }
            app(\App\Services\AuditTrail::class)->record(null, 'user.admin_bootstrapped', 'user', $user->id);
        }
    }, 3);
    $this->info('Admin ready. Sign in again and configure MFA.');
})->purpose('Privileged local CLI only: promote a dedicated verified identity');

Artisan::command('cutlane:reconcile-qris', function () {
    if (!\App\Services\Payments\DokuQris::ready()) return;
    $rows=\Illuminate\Support\Facades\DB::table('payments')->where('provider','doku_qris')->whereIn('status',['creating','pending','review'])->where('created_at','<=',now()->subSeconds(60))->where(fn($q)=>$q->whereNull('last_checked_at')->orWhere('last_checked_at','<=',now()->subSeconds(60)))->orderBy('last_checked_at')->limit(20)->get();
    foreach($rows as $row) {
        $claimed=\Illuminate\Support\Facades\DB::table('payments')->where('id',$row->id)->where(fn($q)=>$q->whereNull('last_checked_at')->orWhere('last_checked_at','<=',now()->subSeconds(60)))->update(['last_checked_at'=>now()]);
        if(!$claimed) continue;
        $tenant=\App\Models\Tenant::find($row->tenant_id);
        if(!$tenant)continue;
        try { app(\App\Tenancy\TenantContext::class)->run($tenant,fn()=>app(\App\Services\Payments\QrisPayments::class)->reconcile($tenant,\App\Models\Payment::findOrFail($row->id))); }
        catch(\Throwable) { $this->warn('QRIS verification pending: '.$row->reference); }
    }
});
\Illuminate\Support\Facades\Schedule::command('cutlane:reconcile-qris')->everyMinute()->withoutOverlapping();
