<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\Address;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// F02 - Alamat. Setiap user hanya bisa mengakses alamat miliknya.
class AddressController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $addresses = $request->user()->addresses()
            ->orderByDesc('is_default')->latest('id')->get();

        return response()->json(['success' => true, 'data' => $addresses]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules());

        $address = DB::transaction(function () use ($request, $data) {
            $isFirst = ! $request->user()->addresses()->exists();
            $address = $request->user()->addresses()->create([...$data, 'is_default' => false]);

            if ($isFirst || $request->boolean('is_default')) {
                $this->makeDefault($request, $address);
            }

            return $address;
        });

        return response()->json(['success' => true, 'data' => $address->fresh()], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $address = $request->user()->addresses()->findOrFail($id);
        $address->update($request->validate($this->rules()));

        return response()->json(['success' => true, 'data' => $address]);
    }

    public function setDefault(Request $request, int $id): JsonResponse
    {
        $address = $request->user()->addresses()->findOrFail($id);
        DB::transaction(fn () => $this->makeDefault($request, $address));

        return response()->json(['success' => true, 'data' => $address->fresh()]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $address = $request->user()->addresses()->findOrFail($id);

        DB::transaction(function () use ($request, $address) {
            $address->delete();

            // Kalau alamat utama dihapus, alamat terbaru menggantikannya.
            if ($address->is_default) {
                $request->user()->addresses()->latest('id')->first()?->update(['is_default' => true]);
            }
        });

        return response()->json(['success' => true, 'message' => 'Alamat dihapus.']);
    }

    private function makeDefault(Request $request, Address $address): void
    {
        $request->user()->addresses()->update(['is_default' => false]);
        $request->user()->addresses()->whereKey($address->id)->update(['is_default' => true]);
    }

    private function rules(): array
    {
        return [
            'recipient_name' => 'required|string|max:100',
            'phone' => ['required', 'regex:/^\+?[0-9]{8,15}$/'],
            'address' => 'required|string|max:500',
            'city' => 'required|string|max:100',
            'province' => 'required|string|max:100',
            'postal_code' => 'required|digits:5',
        ];
    }
}
