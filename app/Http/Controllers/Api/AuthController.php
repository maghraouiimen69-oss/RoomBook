<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Register a new regular user and return a Sanctum token.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'], // auto-hashed by the model cast
            'role' => UserRole::User,        // force default role; never trust client
        ]);

        $token = $user->createToken('api-token', $this->abilitiesFor($user))->plainTextToken;

        return response()->json([
            'message' => 'Registered successfully.',
            'user' => new UserResource($user),
            'token' => $token, // plain-text token (shown only once)
        ], 201);
    }

    /**
     * Login and return a new Sanctum token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            // 422 with a validation-style error keeps responses consistent.
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        $token = $user->createToken('api-token', $this->abilitiesFor($user))->plainTextToken;

        return response()->json([
            'message' => 'Logged in successfully.',
            'user' => new UserResource($user),
            'token' => $token,
        ]);
    }

    /**
     * Logout: revoke ONLY the current access token.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }

    /**
     * Return the authenticated user.
     */
    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    /**
     * Token abilities derived from role.
     * - user:  reservations:read, reservations:write
     * - admin: + rooms:manage
     */
    private function abilitiesFor(User $user): array
    {
        $abilities = ['reservations:read', 'reservations:write'];

        if ($user->isAdmin()) {
            $abilities[] = 'rooms:manage';
        }

        return $abilities;
    }
}
