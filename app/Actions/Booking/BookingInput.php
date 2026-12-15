<?php

namespace App\Actions\Booking;

use Carbon\CarbonImmutable;

final readonly class BookingInput
{
    /** @param list<int> $serviceIds */
    public function __construct(public string $requestKey, public int $barberId, public array $serviceIds, public CarbonImmutable $startsAt, public ?string $notes) {}

    public function hash(): string
    {
        $ids = $this->serviceIds;
        sort($ids, SORT_NUMERIC);

        return hash('sha256', json_encode([$this->barberId, $ids, $this->startsAt->utc()->toIso8601String(), $this->notes], JSON_THROW_ON_ERROR));
    }
}
