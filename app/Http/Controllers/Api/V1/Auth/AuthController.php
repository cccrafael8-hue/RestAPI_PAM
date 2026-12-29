<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Kreait\Laravel\Firebase\Facades\Firebase;

/**
 * F01 - Registrasi & Login.
 *
 * Aplikasi Flutter login/registrasi lewat Firebase Authentication
 * (email/password atau Google Sign-In), lalu menukar Firebase ID Token
 * menjadi token API (Sanctum) di endpoint ini.
 */
class AuthController extends Controller
{
    /**
     * Tukar Firebase ID Token menjadi token API.
     *
     * Role TIDAK pernah diterima dari client: user baru selalu 'customer'.
     * Akun admin dibuat dengan mengubah kolom users.role langsung di database.
     */
    public function firebase(Request $request): JsonResponse
    {
        $request->validate(['id_token' => 'required|string']);

        try {
            $token = Firebase::auth()->verifyIdToken(
                $request->id_token,
                checkIfRevoked: false,
                leewayInSeconds: 300,
            );
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Token tidak valid',
            ], 401);
        }

        $claims = $token->claims();
        $email = $claims->get('email');

        $user = User::firstOrCreate(
            ['firebase_uid' => $claims->get('sub')],
            [
                'name' => $claims->get('name') ?? $email,
                'email' => $email,
                'password' => Str::random(40),
                'role' => 'customer',
                'photo_url' => $claims->get('picture'),
            ]
        );

        // Sinkronkan nama/foto terbaru dari Firebase bila tersedia.
        $updates = array_filter([
            'name' => $claims->get('name'),
            'photo_url' => $claims->get('picture'),
        ], fn ($value) => filled($value));

        if ($updates !== []) {
            $user->fill($updates)->save();
        }

        return response()->json([
            'success' => true,
            'token' => $user->createToken('flutter')->plainTextToken,
            'user' => $this->userPayload($user),
        ]);
    }

    /**
     * Data pengguna yang sedang login (untuk cek sesi saat aplikasi dibuka).
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'user' => $this->userPayload($request->user()),
        ]);
    }

    /**
     * Logout: cabut token API yang sedang dipakai.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Berhasil logout.',
        ]);
    }

    /**
     * @return array{id: int, name: string, email: string, phone: ?string, role: string, photo_url: ?string}
     */
    private function userPayload(User $user): array
    {
        $role = $user->isAdmin() ? 'admin' : ($user->role ?? 'customer');

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $role,
            'photo_url' => $user->photo_url,
        ];
    }
}
