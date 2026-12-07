<?php

namespace App\Http\Requests;

use App\Enums\ReservationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // policy checked in controller
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
            'start_at' => ['required', 'date', 'after:now'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'purpose' => ['required', 'string', 'max:255'],
        ];

        // Status is an admin-only field. For regular users it is simply ignored,
        // so new reservations use the database default (pending).
        if ($this->user()?->isAdmin()) {
            $rules['status'] = ['sometimes', 'string', Rule::enum(ReservationStatus::class)];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'start_at.after' => 'The start time cannot be in the past.',
            'end_at.after' => 'The end time must be after the start time.',
        ];
    }
}
