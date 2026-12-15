<?php

namespace App\Http\Controllers\Backend;

use App\Actions\Booking\BookingInput;
use App\Actions\Booking\CreateBooking;
use App\Actions\Booking\TransitionBooking;
use App\Enums\BookingStatus;
use App\Enums\TenantRole;
use App\Http\Requests\Backend\CreateBookingRequest;
use App\Models\BarberProfile;
use App\Models\Booking;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\BookingPolicy;
use App\Tenancy\TenantAccess;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class BookingController
{
    public function __construct(private TenantContext $context, private BookingPolicy $policy, private TenantAccess $access) {}

    public function store(CreateBookingRequest $request, CreateBooking $action): JsonResponse
    {
        $data = $request->validated();
        $booking = $action->handle($this->tenant(), $this->actor($request), new BookingInput(
            strtolower($data['request_key']), (int) $data['barber_id'], array_map('intval', $data['service_ids']), CarbonImmutable::parse($data['starts_at']), $data['notes'] ?? null,
        ));

        return response()->json(['data' => $this->present($booking)], $booking->wasRecentlyCreated ? 201 : 200);
    }

    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $tenant = $this->tenant();
        $query = Booking::query();
        if (! $this->access->manage($actor, $tenant)) {
            $membership = $this->access->member($actor, $tenant);
            $query->where(function ($query) use ($actor, $membership): void {
                $query->where('customer_id', $actor->id);
                if ($membership?->role === TenantRole::Barber) {
                    $query->orWhereIn('barber_profile_id', BarberProfile::query()->where('membership_id', $membership->id)->select('id'));
                }
            });
        }
        $page = $query->orderByDesc('starts_at')->orderByDesc('id')->paginate(20);
        $page->through(fn (Booking $booking) => $this->present($booking));

        return response()->json($page);
    }

    public function show(Request $request, string $tenantSlug, string $reference): JsonResponse
    {
        $booking = Booking::query()->where('reference', $reference)->firstOrFail();
        abort_unless($this->policy->view($this->actor($request), $booking), 404);

        return response()->json(['data' => [...$this->present($booking), 'notes' => $booking->notes, 'payment' => app(\App\Services\Payments\QrisPayments::class)->present($booking->payments()->where('provider','doku_qris')->latest('id')->first(), (int)$booking->customer_id === (int)$request->user()->id), 'items' => $booking->items()->orderBy('id')->get(['service_id', 'service_name', 'duration_minutes', 'price_minor'])]]);
    }

    public function transition(Request $request, string $tenantSlug, string $reference, TransitionBooking $action): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['cancelled', 'checked_in', 'in_progress', 'completed', 'no_show'])]]);
        $booking = $action->handle($this->tenant(), $this->actor($request), $reference, BookingStatus::from($data['status']));

        return response()->json(['data' => $this->present($booking)]);
    }

    /** @return array<string, mixed> */
    private function present(Booking $booking): array
    {
        return $booking->only(['reference', 'branch_id', 'barber_profile_id', 'status', 'starts_at', 'ends_at', 'total_minor', 'currency', 'hold_until', 'payment_mode']);
    }

    private function tenant(): Tenant
    {
        return $this->context->current() ?? abort(404);
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $this->access->eligible($actor), 403);

        return $actor;
    }
}
