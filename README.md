# RoomBook API

A back-end-only REST API to manage room reservations (classrooms, meeting rooms, labs) for a university or coworking space. Built with **Laravel 13** and **Laravel Sanctum** (token authentication). No front-end — test with Postman or automated tests.

## Requirements

- PHP 8.3+ (this project was built on PHP 8.5)
- Composer
- MySQL (or SQLite for quick local dev)
- Git

## Installation

```bash
git clone https://github.com/maghraouiimen69-oss/RoomBook.git
cd RoomBook
composer install
cp .env.example .env
php artisan key:generate
```

Configure your database in `.env` (for MySQL set `DB_CONNECTION=mysql` and the `DB_*` values). For a quick local run you can use SQLite:

```bash
# create the SQLite file (PowerShell)
New-Item -ItemType File -Force database/database.sqlite
# in .env set: DB_CONNECTION=sqlite  (and comment/remove DB_HOST/DB_DATABASE/...)
```

Then migrate and seed:

```bash
php artisan migrate --seed
php artisan serve
```

The API is available at `http://127.0.0.1:8000/api`.

## Browser demo UI

The project includes a small browser UI for demonstration/defence. It uses the same API, so you can log in and do CRUD from the browser instead of only reading JSON.

```text
http://127.0.0.1:8000
```

(`/` redirects to `/app.html`.)

Features:
- login / register / logout
- rooms list and filters for everyone; create, edit, delete only for admins (separate admin panel)
- reservations list and filters (users see their own, admins see all), create, edit, delete
- reservation status is admin-only: users create `pending` reservations, admins confirm or cancel
- room availability checker
- JSON error messages from the API

Role separation: a regular user never sees the room form, the room Edit/Delete buttons, or the reservation Status field. The API also rejects room writes with `403` and ignores `status` from regular users, so hiding the UI is only the first layer.

Demo logins: `admin@example.com` / `password` (admin) and `user@example.com` / `password` (regular user).

The pages are static files (`public/app.html`, `public/app.css`, `public/app.js`), so there is no npm/build step. The API remains back-end-only; this is just a test/demo client.

## Test accounts (seeded)

| Role  | Email               | Password |
|-------|---------------------|----------|
| Admin | admin@example.com   | password |
| User  | user@example.com    | password |

> The seeder creates 1 admin, 4 regular users, 10 active rooms with readable names (Main Auditorium, Computer Lab 1, Meeting Room 2, ...), and 30 non-overlapping reservations.

## Authentication (Sanctum personal access tokens)

1. `POST /api/login` (or `/api/register`) to receive a plain-text `token`.
2. Send it on every protected request:
   - Header: `Authorization: Bearer <token>`
   - Header: `Accept: application/json`

Token abilities by role (issued at login/register):
- **user**: `reservations:read`, `reservations:write`
- **admin**: `reservations:read`, `reservations:write`, `rooms:manage`

`POST /api/logout` revokes **only the current token**.

## Endpoints

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| POST | `/api/register` | public | Register (role forced to `user`) |
| POST | `/api/login` | public (throttled 5/min) | Login, returns token + user |
| POST | `/api/logout` | token | Revoke current token |
| GET | `/api/me` | token | Current user |
| GET | `/api/rooms` | token | List rooms (paginated, filterable) |
| GET | `/api/rooms/{room}` | token | Show a room |
| GET | `/api/rooms/{room}/availability?date=YYYY-MM-DD` | token | Free slots for a day (bonus) |
| POST | `/api/rooms` | admin (`rooms:manage`) | Create room |
| PUT/PATCH | `/api/rooms/{room}` | admin (`rooms:manage`) | Update room |
| DELETE | `/api/rooms/{room}` | admin (`rooms:manage`) | Delete room (409 if future reservations) |
| GET | `/api/reservations` | token | List reservations (user=own, admin=all) |
| GET | `/api/reservations/{reservation}` | token | Show (owner or admin) |
| POST | `/api/reservations` | token | Create (user_id from token) |
| PUT/PATCH | `/api/reservations/{reservation}` | token | Update (owner or admin) |
| DELETE | `/api/reservations/{reservation}` | token | Delete (owner or admin) |

### Filters & pagination

- Pagination: `?per_page=` (default 15, max 50). Responses use Laravel's resource pagination (`data`, `links`, `meta`).
- Rooms: `?search=` (name/location), `?min_capacity=`, `?location=`, `?available_from=YYYY-MM-DD HH:MM:SS&available_to=...`
- Reservations: `?date=YYYY-MM-DD`, `?room_id=`, `?status=pending|confirmed|cancelled`

## Example request/response

**Login**
```http
POST /api/login
Accept: application/json
Content-Type: application/json

{ "email": "admin@example.com", "password": "password" }
```
```json
{
  "message": "Logged in successfully.",
  "user": { "id": 1, "name": "Admin User", "email": "admin@example.com", "role": "admin", "created_at": "..." },
  "token": "1|plainTextToken..."
}
```

**Create a reservation**
```http
POST /api/reservations
Authorization: Bearer <token>
Accept: application/json
Content-Type: application/json

{
  "room_id": 1,
  "start_at": "2026-12-10 10:00:00",
  "end_at": "2026-12-10 12:00:00",
  "purpose": "Team meeting"
}
```
```json
{
  "data": {
    "id": 31,
    "room_id": 1,
    "user_id": 1,
    "start_at": "2026-12-10T10:00:00.000000Z",
    "end_at": "2026-12-10T12:00:00.000000Z",
    "purpose": "Team meeting",
    "status": "pending",
    "room": { "...": "..." },
    "user": { "...": "..." }
  }
}
```

**Validation / error shape (JSON)**
```json
{ "message": "The end time must be after the start time.", "errors": { "end_at": ["..."] } }
```
Errors use consistent JSON: 401 unauthenticated, 403 forbidden, 404 not found, 409 conflict, 422 validation.

## Running tests

```bash
php artisan test
```

Tests use an in-memory SQLite database (`phpunit.xml`) and `RefreshDatabase`.

## Postman

Import `postman/RoomBook.postman_collection.json`. Set collection variables:
- `base_url` = `http://127.0.0.1:8000`
- `token` = (auto-filled by the Login request test script)

The collection includes auth, rooms (CRUD + filters) and reservations (CRUD, overlap, forbidden cases).

## Bonus features implemented

- **Login rate limiting:** POST /api/login is throttled (	hrottle:5,1).
- **Token expiration:** config/sanctum.php reads SANCTUM_EXPIRATION (default 120 minutes). Set in .env / .env.example.
- **Soft deletes:** ooms and eservations use SoftDeletes (deleted_at), so deleted records are kept for history/auditing.
- **Reservation confirmation email (queued):** on reservation creation a ReservationConfirmed mailable (implements ShouldQueue) is queued to the user. With QUEUE_CONNECTION=database run php artisan queue:work.
- **Availability endpoint:** GET /api/rooms/{room}/availability?date=YYYY-MM-DD returns free slots for that day (working hours 08:00-18:00), excluding non-cancelled reservations.

## Concepts to know (defense)

### How the overlap query works (and why)
Two time ranges overlap iff each starts before the other ends. For a new reservation `[start, end)` against an existing one:
```
existing.start_at < new.end_at  AND  existing.end_at > new.start_at
```
- Strict `<` / `>` means **back-to-back is allowed** (one ends exactly when the next starts) — there is no shared minute.
- We also filter `status != cancelled` because cancelled reservations free the room.
- On **update** we exclude the current reservation (`whereKeyNot($ignoreId)`) so a reservation doesn’t conflict with itself.
- The check is scoped to the same `room_id` and backed by an index on `(room_id, start_at, end_at)` for speed. Implemented as `Reservation::scopeOverlapping()` and reused by the `Room::scopeAvailableBetween()` filter.

### Policy vs Gate (and why each is used here)
- A **Policy** (`ReservationPolicy`) is a class that organizes authorization around a **model** (Reservation): `viewAny/view/create/update/delete` receive the user and the specific reservation, so it answers “can *this* user act on *this* reservation?”. Used to enforce owner-or-admin rules.
- A **Gate** (`manage-rooms`) is a simple closure ability not tied to a single model instance. Used for the admin-only room administration (`can:manage-rooms` / ability `rooms:manage`), a clear yes/no capability.
Both are used: Policy for per-reservation ownership, Gate for the admin room capability.

### Sanctum tokens and abilities
- `createToken('api-token', $abilities)` issues a **personal access token**; the API returns the plain-text token once, while only a SHA-256 hash is stored in `personal_access_tokens`.
- The client sends `Authorization: Bearer <token>`. `auth:sanctum` authenticates the user from it.
- **Abilities** are scopes on the token: user gets `reservations:read, reservations:write`; admin also gets `rooms:manage`. Routes check them with `ability:` / `abilities:` middleware and gates (`tokenCan()` is the programmatic equivalent).
- **Revocation:** logout calls `$request->user()->currentAccessToken()->delete()` which removes only the current token (other devices/sessions keep theirs).

### Why Form Requests, API Resources and a Service/scope keep controllers thin
- **Form Requests** hold validation (and authorization) rules per action, so controllers never manually validate and invalid input is rejected consistently (422) before controller logic runs.
- **API Resources** shape the JSON output (and hide/internalize fields) in one place, using `whenLoaded()` to include relations only when eager-loaded (no N+1, stable contract).
- A **Service/scope** (`ReservationService` + `scopeOverlapping`) holds business rules (overlap, inactive room) in one reusable, testable place, so controllers only orchestrate: authorize -> validate -> call service -> persist -> return resource.

