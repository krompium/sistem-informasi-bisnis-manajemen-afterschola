<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Form publik punya limiter sendiri (`public-forms`): 5 kiriman per menit per form per IP,
 * dan tidak ikut terpakai oleh GET data publik yang dimuat setiap halaman.
 */
class PublicFormRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_browsing_public_pages_does_not_use_up_the_form_quota(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->getJson('/api/public/auth-config')->assertOk();
        }

        // Isian kosong → 422 validasi, bukan 429: kuota form masih utuh.
        $this->postJson('/api/public/trial-waitlists', [])->assertStatus(422);
    }

    public function test_each_form_is_limited_to_five_per_minute_without_blocking_other_forms(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/public/trial-waitlists', [])->assertStatus(422);
        }
        $this->postJson('/api/public/trial-waitlists', [])->assertStatus(429);

        $this->postJson('/api/public/school-partnerships', [])->assertStatus(422);
    }
}
