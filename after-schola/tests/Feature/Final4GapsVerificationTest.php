<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\MakesFinanceFixtures;
use Tests\TestCase;

class Final4GapsVerificationTest extends TestCase
{
    use MakesFinanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_backfilled_google_user_who_knows_password_self_heals_has_password_on_login(): void
    {
        $parent = $this->makeUser('parent');
        $parent->forceFill([
            'email' => 'legacy.google@gmail.com',
            'google_id' => 'google-legacy-999',
            'password' => Hash::make('sandilama123'),
            'has_password' => false,
        ])->save();

        // Wrong password still shows helpful GOOGLE_ONLY_ACCOUNT
        $this->postJson('/api/login', [
            'email' => 'legacy.google@gmail.com',
            'password' => 'salah999',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'GOOGLE_ONLY_ACCOUNT');

        // Correct password logs in cleanly AND self-heals has_password = true
        $this->postJson('/api/login', [
            'email' => 'legacy.google@gmail.com',
            'password' => 'sandilama123',
        ])->assertOk()
            ->assertJsonPath('user.has_password', true);

        $this->assertTrue(User::findOrFail($parent->id)->hasLocalPassword());
    }
}
