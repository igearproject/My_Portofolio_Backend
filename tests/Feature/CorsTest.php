<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_allowed_origin_is_reflected(): void
    {
        $origin = 'http://localhost:3000';

        $this->withHeaders(['Origin' => $origin])
            ->getJson('/api/pages-publish')
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', $origin);
    }

    public function test_unknown_origin_is_not_allowed(): void
    {
        $origin = 'https://evil.example';

        $response = $this->withHeaders(['Origin' => $origin])
            ->getJson('/api/pages-publish')
            ->assertOk();

        $this->assertNotSame($origin, $response->headers->get('Access-Control-Allow-Origin'));
    }
}
