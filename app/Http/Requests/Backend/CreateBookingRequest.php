<?php

namespace App\Http\Requests\Backend;

use Illuminate\Foundation\Http\FormRequest;

final class CreateBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'request_key' => ['required', 'uuid'],
            'barber_id' => ['required', 'integer', 'min:1'],
            'service_ids' => ['required', 'array', 'list', 'min:1', 'max:8'],
            'service_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i:sP'],
            'notes' => ['nullable', 'string', 'max:500'],
            'tenant_id' => ['prohibited'], 'customer_id' => ['prohibited'], 'total_minor' => ['prohibited'],
            'status' => ['prohibited'], 'currency' => ['prohibited'], 'ends_at' => ['prohibited'], 'branch_id' => ['prohibited'],
        ];
    }
}
