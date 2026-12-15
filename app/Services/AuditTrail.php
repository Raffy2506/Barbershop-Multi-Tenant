<?php

namespace App\Services;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use LogicException;

final class AuditTrail
{
    public function record(?User $actor, string $action, string $subject, int $id): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Audit writes must be transactional.');
        }
        DB::table('audit_logs')->insert([
            'tenant_id' => app(TenantContext::class)->current()?->id,
            'actor_id' => $actor?->id,
            'action' => $action,
            'subject_type' => $subject,
            'subject_id' => $id,
            'created_at' => now(),
        ]);
    }
}
