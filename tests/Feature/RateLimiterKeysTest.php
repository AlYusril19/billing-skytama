<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** Limiter bernama berkunci per route + pelaku (bukan satu kunci bersama seperti throttle:N,1). */
class RateLimiterKeysTest extends TestCase
{
    private function keyFor(string $limiter, string $routeName, ?User $user = null, string $ip = '10.0.0.1'): string
    {
        $request = Request::create('/x', 'POST', server: ['REMOTE_ADDR' => $ip]);
        $route = (new Route('POST', 'x', fn () => null))->name($routeName);
        $request->setRouteResolver(fn () => $route);
        $request->setUserResolver(fn () => $user);

        return RateLimiter::limiter($limiter)($request)->key;
    }

    public function test_strict_limits_are_separate_per_route_and_actor(): void
    {
        $a = new User;
        $a->id = 1;
        $b = new User;
        $b->id = 2;

        $this->assertNotSame($this->keyFor('sensitive', 'routers.test', $a), $this->keyFor('sensitive', 'online-payments.check', $a));
        $this->assertNotSame($this->keyFor('sensitive', 'routers.test', $a), $this->keyFor('sensitive', 'routers.test', $b));
        $this->assertSame($this->keyFor('sensitive', 'routers.test', $a, '1.1.1.1'), $this->keyFor('sensitive', 'routers.test', $a, '2.2.2.2'));
        $this->assertNotSame($this->keyFor('login', 'login', null, '1.1.1.1'), $this->keyFor('login', 'login', null, '2.2.2.2'));
    }

    public function test_limits_keep_previous_numbers(): void
    {
        $limits = collect(['login' => 10, 'sensitive' => 10, 'notify' => 20, 'action' => 30, 'api' => 60, 'public-pay' => 30, 'gateway-callback' => 120])
            ->map(fn ($n, $name) => RateLimiter::limiter($name)(Request::create('/'))->maxAttempts);

        $this->assertSame(['login' => 10, 'sensitive' => 10, 'notify' => 20, 'action' => 30, 'api' => 60, 'public-pay' => 30, 'gateway-callback' => 120], $limits->all());
    }
}
