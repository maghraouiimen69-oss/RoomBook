<?php

namespace App\Http\Requests;

use App\Enums\ReservationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateReservationRequest extends FormRequest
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
            'room_id' => ['sometimes', 'required', 'integer', 'exists:rooms,id'],
            // On update we still require start_at not in the past when it's being changed.
            'start_at' => ['sometimes', 'required', 'date', 'after:now'],
            // end_at must be after start_at; we also compare against the current value below.
            'end_at' => ['sometimes', 'required', 'date'],
            'purpose' => ['sometimes', 'required', 'string', 'max:255'],
        ];

        // Status is an admin-only field. Regular users cannot change it.
        if ($this->user()?->isAdmin()) {
            $rules['status'] = ['sometimes', 'string', Rule::enum(ReservationStatus::class)];
        }

        return $rules;
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $reservation = $this->route('reservation');
            $start = $this->input('start_at', $reservation?->start_at);
            $end = $this->input('end_at', $reservation?->end_at);

            if ($start && $end && strtotime((string) $end) <= strtotime((string) $start)) {
                $validator->errors()->add('end_at', 'The end time must be after the start time.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'start_at.after' => 'The start time cannot be in the past.',
        ];
    }
}
