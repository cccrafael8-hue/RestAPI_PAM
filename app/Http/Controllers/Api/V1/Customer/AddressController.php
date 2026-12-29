<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\Address;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * F02 - Kelola Alamat pengiriman pelanggan.
 *
 * Semua alamat hanya bisa diakses pemiliknya. Alamat pertama otomatis
 * menjadi alamat utama, dan alamat utama tidak bisa dihapus.
 */
class AddressController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $addresses = $request->user()->addresses()
            ->orderByDesc('is_default')
            ->latest('id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $addresses->map(fn (Address $address) => $this->addressPayload($address))->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $user = $request->user();

        $address = DB::transaction(function () use ($data, $user) {
            $isFirst = ! $user->addresses()->exists();
            $makeDefault = $isFirst || ! empty($data['is_default']);

            if ($makeDefault) {
                $user->addresses()->update(['is_default' => false]);
            }

            return $user->addresses()->create([
                ...$data,
                'is_default' => $makeDefault,
            ]);
        });

        return response()->json([
            'success' => true,
            'data' => $this->addressPayload($address),
        ], 201);
    }

    public function show(Request $request, Address $address): JsonResponse
    {
        $this->ensureOwner($request, $address);

        return response()->json([
            'success' => true,
            'data' => $this->addressPayload($address),
        ]);
    }

    public function update(Request $request, Address $address): JsonResponse
    {
        $this->ensureOwner($request, $address);

        $data = $this->validated($request);
        $user = $request->user();

        DB::transaction(function () use ($data, $user, $address) {
            $makeDefault = ! empty($data['is_default']);

            if ($makeDefault) {
                $user->addresses()->whereKeyNot($address->id)
                    ->update(['is_default' => false]);
            }

            $address->fill([
                ...$data,
                // Alamat utama yang sedang diedit tetap utama kecuali
                // alamat lain dipilih sebagai utama.
                'is_default' => $makeDefault || $address->is_default,
            ])->save();
        });

        return response()->json([
            'success' => true,
            'data' => $this->addressPayload($address->fresh()),
        ]);
    }

    public function destroy(Request $request, Address $address): JsonResponse
    {
        $this->ensureOwner($request, $address);

        if ($address->is_default) {
            return response()->json([
                'success' => false,
                'message' => 'Alamat utama tidak bisa dihapus. Pilih alamat lain sebagai alamat utama terlebih dahulu.',
            ], 422);
        }

        $address->delete();

        return response()->json([
            'success' => true,
            'message' => 'Alamat berhasil dihapus.',
        ]);
    }

    public function setDefault(Request $request, Address $address): JsonResponse
    {
        $this->ensureOwner($request, $address);

        DB::transaction(function () use ($request, $address) {
            $request->user()->addresses()->whereKeyNot($address->id)
                ->update(['is_default' => false]);
            $address->update(['is_default' => true]);
        });

        return response()->json([
            'success' => true,
            'data' => $this->addressPayload($address->fresh()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'label' => 'nullable|string|max:50',
            'recipient_name' => 'required|string|max:150',
            'phone' => 'required|string|max:30',
            'address' => 'required|string|max:500',
            'city' => 'nullable|string|max:100',
            'province' => 'nullable|string|max:100',
            'district' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'is_default' => 'nullable|boolean',
        ]);
    }

    private function ensureOwner(Request $request, Address $address): void
    {
        abort_unless($address->user_id === $request->user()->id, 403, 'Ini bukan alamatmu');
    }

    /**
     * @return array<string, mixed>
     */
    private function addressPayload(Address $address): array
    {
        return [
            'id' => $address->id,
            'label' => $address->label,
            'recipient_name' => $address->recipient_name,
            'phone' => $address->phone,
            'address' => $address->address,
            'city' => $address->city,
            'province' => $address->province,
            'district' => $address->district,
            'postal_code' => $address->postal_code,
            'latitude' => $address->latitude !== null ? (float) $address->latitude : null,
            'longitude' => $address->longitude !== null ? (float) $address->longitude : null,
            'is_default' => (bool) $address->is_default,
        ];
    }
}
