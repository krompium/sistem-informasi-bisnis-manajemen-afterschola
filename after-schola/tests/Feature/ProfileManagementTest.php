<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

/**
 * Account self-service (ORT-15): update own profile (name, phone) and change own password.
 */
class ProfileManagementTest extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_authenticated_user_can_update_name_and_phone_without_escalating_privileges(): void
    {
        $parent = $this->makeUser('parent');
        Sanctum::actingAs($parent);

        $this->putJson('/api/me/profile', [
            'name' => 'Ibu Hana Baru',
            'phone' => '081234567890',
            'branch_scope' => 'all',
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('data.name', 'Ibu Hana Baru')
            ->assertJsonPath('data.phone', '081234567890');

        $fresh = $parent->fresh();
        $this->assertSame('Ibu Hana Baru', $fresh->name);
        $this->assertSame('081234567890', $fresh->phone);
        $this->assertTrue($fresh->is_active);
        $this->assertFalse($fresh->hasRole('management'));
    }

    public function test_user_can_change_password_and_other_device_tokens_are_revoked(): void
    {
        $user = $this->makeUser('trainer');
        $otherToken = $user->createToken('perangkat-lama')->accessToken;
        $currentPlain = $user->createToken('perangkat-sekarang')->plainTextToken;
        $currentToken = PersonalAccessToken::findToken($currentPlain);

        $this->withHeader('Authorization', 'Bearer '.$currentPlain)
            ->putJson('/api/me/password', [
                'current_password' => 'password',
                'password' => 'rahasia-baru-99',
                'password_confirmation' => 'rahasia-baru-99',
            ])->assertOk()->assertJsonStructure(['message']);

        $this->assertTrue(Hash::check('rahasia-baru-99', $user->fresh()->password));
        $this->assertNull(PersonalAccessToken::find($otherToken->id));
        $this->assertNotNull(PersonalAccessToken::find($currentToken->id));
    }

    public function test_password_change_validates_current_password_and_strength(): void
    {
        $user = $this->makeUser('parent');
        Sanctum::actingAs($user);

        $this->putJson('/api/me/password', [
            'current_password' => 'salah-banget',
            'password' => 'rahasia-baru-99',
            'password_confirmation' => 'rahasia-baru-99',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->putJson('/api/me/password', [
            'current_password' => 'password',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->putJson('/api/me/password', [
            'current_password' => 'password',
            'password' => '123',
            'password_confirmation' => '123',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }
}
