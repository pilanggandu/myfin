<?php

namespace Tests\Feature;

use App\Models\Space;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageSpeedOptimizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_has_landmark_heading_meta_description_and_self_hosted_assets(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSee('<main id="main-content"', false);
        $response->assertSee('<h1 class="text-2xl font-serif text-charcoal font-normal">Masuk ke Akun Anda</h1>', false);
        $response->assertSee('<meta name="description" content="Masuk ke akun ARUS Keuangan', false);
        $response->assertSee('rel="preload" as="font"', false);
        $response->assertSee('dm-sans-variable-normal', false);
        $response->assertSee('dm-serif-display-400-normal', false);
        $response->assertDontSee('fonts.googleapis.com', false);
        $response->assertDontSee('fonts.gstatic.com', false);
        $response->assertSee('/build/assets/guest-', false);
        $response->assertDontSee('/build/assets/app-', false);
        $response->assertDontSee('/build/assets/auto-', false);
    }

    public function test_guest_auth_pages_render_main_landmark_h1_and_meta_description(): void
    {
        config(['arus.registration_open' => true]);

        foreach (['/register', '/forgot-password'] as $path) {
            $response = $this->get($path);

            $response->assertOk();
            $response->assertSee('<main id="main-content"', false);
            $response->assertSee('<h1 ', false);
            $response->assertSee('<meta name="description"', false);
            $response->assertDontSee('fonts.googleapis.com', false);
        }
    }

    public function test_authenticated_dashboard_uses_self_hosted_fonts_and_meta_description(): void
    {
        $user = User::factory()->create();
        $space = Space::create([
            'name' => 'Keuangan Pribadi',
            'type' => 'personal',
            'owner_id' => $user->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $space->members()->attach($user->id, ['role' => 'owner', 'status' => 'active']);

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();
        $response->assertSee('<main id="main-content"', false);
        $response->assertSee('<meta name="description"', false);
        $response->assertSee('rel="preload" as="font"', false);
        $response->assertDontSee('fonts.googleapis.com', false);
        $response->assertSee('/build/assets/app-', false);
    }

    public function test_web_responses_include_security_headers_and_hsts_only_on_https(): void
    {
        $httpResponse = $this->get('/login');

        $httpResponse->assertOk();
        $httpResponse->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $httpResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $httpResponse->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $httpResponse->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $httpResponse->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $httpResponse->assertHeader('Content-Security-Policy', "frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
        $httpResponse->assertHeaderMissing('Strict-Transport-Security');

        $httpsResponse = $this->get('https://fin.papergode.xyz/login');

        $httpsResponse->assertOk();
        $httpsResponse->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }
}
