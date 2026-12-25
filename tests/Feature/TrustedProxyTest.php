<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_uji-proxy', fn (Request $request): array => [
            'ip' => $request->ip(),
            'secure' => $request->isSecure(),
            'host' => $request->getHost(),
        ]);
    }

    protected function tearDown(): void
    {
        Request::setTrustedProxies([], -1);

        parent::tearDown();
    }

    public function test_visitor_address_is_read_from_a_trusted_proxy(): void
    {
        config(['trustedproxy.proxies' => '173.245.48.0/20, 2400:cb00::/32']);

        $this->visitThrough('173.245.48.10')
            ->assertJson(['ip' => '203.0.113.7', 'secure' => true, 'host' => 'ppdb.example.test']);
    }

    public function test_forwarded_headers_from_an_unknown_address_are_ignored(): void
    {
        config(['trustedproxy.proxies' => '173.245.48.0/20']);

        $this->visitThrough('198.51.100.5')
            ->assertJson(['ip' => '198.51.100.5', 'secure' => false, 'host' => 'ppdb.example.test']);
    }

    public function test_no_proxy_is_trusted_by_default(): void
    {
        $this->assertNull(config('trustedproxy.proxies'));

        $this->visitThrough('173.245.48.10')->assertJson(['ip' => '173.245.48.10', 'secure' => false]);
    }

    private function visitThrough(string $proxyAddress): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $proxyAddress])
            ->withHeaders([
                'X-Forwarded-For' => '203.0.113.7',
                'X-Forwarded-Proto' => 'https',
                'X-Forwarded-Host' => 'situs-palsu.example.test',
            ])
            ->get('http://ppdb.example.test/_uji-proxy');
    }
}
