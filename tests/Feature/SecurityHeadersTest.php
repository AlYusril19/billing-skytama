<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Header keamanan standar dipasang di semua respons (App\Http\Middleware\SecurityHeaders).
 */
class SecurityHeadersTest extends TestCase
{
    public function test_security_headers_are_sent(): void
    {
        $response = $this->get('/login');

        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('Strict-Transport-Security'); // bukan production

        $this->getJson('/up')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_hsts_only_in_production_over_https(): void
    {
        $this->app['env'] = 'production';

        $this->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }
}
