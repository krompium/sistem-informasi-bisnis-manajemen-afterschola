<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Concerns\MakesBranchFixtures;
use Tests\TestCase;

/**
 * Production hardening verification: HTTP security headers, strict CORS config, and web token expiration.
 */
class ProductionHardeningTest extends TestCase
{
    use MakesBranchFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_api_responses_include_baseline_security_headers_and_hsts_on_https(): void
    {
        $response = $this->getJson('/api/public/programs')->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=()');
        $this->assertFalse($response->headers->has('Strict-Transport-Security'));

        $httpsResponse = $this->getJson('https://api.afterschola.test/api/public/programs')->assertOk();
        $httpsResponse->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_cors_config_does_not_allow_wildcard_origin(): void
    {
        $origins = config('cors.allowed_origins');

        $this->assertIsArray($origins);
        $this->assertNotEmpty($origins);
        $this->assertNotContains('*', $origins);
    }

    public function test_web_login_token_has_expiration_and_is_rejected_after_ttl(): void
    {
        config(['sanctum.web_token_ttl_days' => 7]);
        $user = $this->makeStaff('parent');

        $login = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk();

        $plainToken = $login->json('token');
        $record = PersonalAccessToken::findToken($plainToken);

        $this->assertNotNull($record);
        $this->assertNotNull($record->expires_at);
        $this->assertTrue($record->expires_at->isFuture());

        $this->withHeader('Authorization', 'Bearer '.$plainToken)
            ->getJson('/api/me')
            ->assertOk();

        // Simulate expired token -> Sanctum must reject with 401.
        $record->forceFill(['expires_at' => Carbon::now()->subMinute()])->save();
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$plainToken)
            ->getJson('/api/me')
            ->assertUnauthorized();
    }
}
