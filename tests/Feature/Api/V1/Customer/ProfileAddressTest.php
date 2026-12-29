<?php

namespace Tests\Feature\Api\V1\Customer;

use App\Models\Address;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileAddressTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): array
    {
        $user = User::factory()->create(['role' => 'customer']);

        return [$user, $user->createToken('flutter')->plainTextToken];
    }

    private function addressData(array $attributes = []): array
    {
        return array_merge([
            'label' => 'Rumah',
            'recipient_name' => 'Wesly',
            'phone' => '081234567890',
            'address' => 'Jl. Merdeka No. 1',
            'city' => 'Laguboti',
            'district' => 'Laguboti',
            'postal_code' => '22381',
            'latitude' => 2.35,
            'longitude' => 99.13,
        ], $attributes);
    }

    public function test_profile_show_and_update(): void
    {
        [$user, $token] = $this->customer();

        $this->withToken($token)->getJson('/api/v1/profile')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.role', 'customer');

        $this->withToken($token)->putJson('/api/v1/profile', [
            'name' => 'Wesly Baru',
            'phone' => '081200001111',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Wesly Baru')
            ->assertJsonPath('data.phone', '081200001111');

        $this->assertSame('081200001111', $user->fresh()->phone);
    }

    public function test_profile_requires_authentication_and_name(): void
    {
        $this->getJson('/api/v1/profile')->assertUnauthorized();

        [, $token] = $this->customer();
        $this->withToken($token)->putJson('/api/v1/profile', ['phone' => '0812'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_profile_photo_upload(): void
    {
        Storage::fake('public');
        [$user, $token] = $this->customer();

        $this->withToken($token)->postJson('/api/v1/profile/photo', [
            'photo' => UploadedFile::fake()->image('foto.jpg', 200, 200),
        ])->assertOk()
            ->assertJsonPath('success', true);

        $this->assertNotNull($user->fresh()->photo_url);
        $this->assertStringContainsString('/storage/profiles/', $user->fresh()->photo_url);
    }

    public function test_first_address_becomes_default_and_default_can_move(): void
    {
        [$user, $token] = $this->customer();

        $first = $this->withToken($token)->postJson('/api/v1/addresses', $this->addressData())
            ->assertCreated()
            ->assertJsonPath('data.is_default', true)
            ->json('data.id');

        $second = $this->withToken($token)->postJson('/api/v1/addresses', $this->addressData([
            'label' => 'Kantor',
            'address' => 'Jl. Sudirman No. 2',
        ]))->assertCreated()
            ->assertJsonPath('data.is_default', false)
            ->json('data.id');

        // Alamat utama tampil paling dulu.
        $this->withToken($token)->getJson('/api/v1/addresses')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $first);

        $this->withToken($token)->putJson("/api/v1/addresses/{$second}/default")
            ->assertOk()
            ->assertJsonPath('data.is_default', true);

        $this->assertFalse(Address::find($first)->is_default);
        $this->assertTrue(Address::find($second)->is_default);
        $this->assertSame(1, $user->addresses()->where('is_default', true)->count());
    }

    public function test_default_address_cannot_be_deleted(): void
    {
        [, $token] = $this->customer();

        $id = $this->withToken($token)->postJson('/api/v1/addresses', $this->addressData())
            ->assertCreated()->json('data.id');

        $this->withToken($token)->deleteJson("/api/v1/addresses/{$id}")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Alamat utama tidak bisa dihapus. Pilih alamat lain sebagai alamat utama terlebih dahulu.');

        $this->assertDatabaseHas('addresses', ['id' => $id]);
    }

    public function test_address_crud_and_ownership(): void
    {
        [$user, $token] = $this->customer();
        [, $otherToken] = $this->customer();

        $id = $this->withToken($token)->postJson('/api/v1/addresses', $this->addressData())
            ->assertCreated()->json('data.id');
        $otherId = $this->withToken($token)->postJson('/api/v1/addresses', $this->addressData([
            'label' => 'Kos',
        ]))->assertCreated()->json('data.id');

        $this->withToken($token)->putJson("/api/v1/addresses/{$otherId}", $this->addressData([
            'label' => 'Kos Baru',
            'city' => 'Balige',
        ]))->assertOk()
            ->assertJsonPath('data.label', 'Kos Baru')
            ->assertJsonPath('data.city', 'Balige');

        // Pengguna lain tidak boleh melihat/mengubah/menghapus alamat ini.
        // Guard di-reset agar token pengguna lain benar-benar dipakai.
        $this->app['auth']->forgetGuards();
        $this->withToken($otherToken)->getJson("/api/v1/addresses/{$id}")->assertForbidden();
        $this->withToken($otherToken)->putJson("/api/v1/addresses/{$id}", $this->addressData())->assertForbidden();
        $this->withToken($otherToken)->deleteJson("/api/v1/addresses/{$otherId}")->assertForbidden();
        $this->withToken($otherToken)->getJson('/api/v1/addresses')
            ->assertOk()->assertJsonCount(0, 'data');

        // Alamat non-utama bisa dihapus pemiliknya.
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->deleteJson("/api/v1/addresses/{$otherId}")->assertOk();
        $this->assertDatabaseMissing('addresses', ['id' => $otherId]);
    }

    public function test_address_validation(): void
    {
        [, $token] = $this->customer();

        $this->withToken($token)->postJson('/api/v1/addresses', [
            'latitude' => 100,
            'longitude' => 200,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['recipient_name', 'phone', 'address', 'latitude', 'longitude']);
    }
}
