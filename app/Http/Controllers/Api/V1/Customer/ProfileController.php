<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// F02 - Profil
class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return $this->respond($request->user());
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'sometimes|required|string|max:100',
            'phone' => 'sometimes|nullable|string|max:20|regex:/^\+?[0-9]{8,15}$/',
        ]);

        $request->user()->update($data);

        return $this->respond($request->user());
    }

    private function respond(User $user): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $user->only('id', 'name', 'email', 'phone', 'photo_url'),
        ]);
    }
}
