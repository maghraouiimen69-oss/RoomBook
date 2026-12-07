<x-mail::message>
# Reservation confirmed

Hello {{ $reservation->user->name }},

Your reservation has been recorded.

- **Room:** {{ $reservation->room->name }} ({{ $reservation->room->location }})
- **Start:** {{ $reservation->start_at }}
- **End:** {{ $reservation->end_at }}
- **Purpose:** {{ $reservation->purpose }}
- **Status:** {{ $reservation->status->value }}

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
