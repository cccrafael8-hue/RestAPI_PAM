<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * F02 - Kelola Profil pelanggan.
 */
class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->userPayload($request->user()),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'phone' => 'nullable|string|max:30',
            'photo_url' => 'nullable|string|max:2048',
        ]);

        $user = $request->user();
        $user->fill($data)->save();

        return response()->json([
            'success' => true,
            'data' => $this->userPayload($user->fresh()),
        ]);
    }

    /**
     * Unggah foto profil (multipart, field "photo", maks 2MB).
     */
    public function uploadPhoto(Request $request): JsonResponse
    {
        $request->validate([
            'photo' => 'required|image|max:2048',
        ]);

        $user = $request->user();
        $path = $request->file('photo')->store('profiles', 'public');

        $user->update(['photo_url' => Storage::disk('public')->url($path)]);

        return response()->json([
            'success' => true,
            'data' => $this->userPayload($user->fresh()),
        ]);
    }

    /**
     * @return array{id: int, name: string, email: string, phone: ?string, photo_url: ?string, role: string}
     */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'photo_url' => $user->photo_url,
            'role' => $user->role ?? 'customer',
        ];
    }
}
