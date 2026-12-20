<?php

namespace Tests\Feature;

use App\Http\Middleware\NotifyChanges;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NotifyChangesTest extends TestCase
{
    public function test_every_successful_business_write_emits_only_a_topic(): void
    {
        config(['restaurant.live' => true]);
        Http::fake(['127.0.0.1:8787/*' => Http::response('', 204)]);
        $middleware = new NotifyChanges();
        $count = 0;
        foreach (app('router')->getRoutes() as $route) {
            $path = $route->uri();
            if (!str_starts_with($path, 'api/') || $path === 'api/auth/logout') {
                continue;
            }
            foreach (array_intersect(['POST', 'PUT', 'PATCH', 'DELETE'], $route->methods()) as $method) {
                $request = Request::create('/'.$path, $method, ['private' => 'not for broadcast']);
                $result = response()->json(['confidential' => 123], 201);
                $this->assertSame($result, $middleware->handle($request, fn () => $result));
                $this->assertCount(++$count, Http::recorded(), "$method $path");
                [$sent] = Http::recorded()->last();
                $this->assertSame('http://127.0.0.1:8787/changed', $sent->url());
                $this->assertTrue($sent->hasHeader('X-QNTD-Topic'));
                $this->assertEmpty($sent->data());
            }
        }
        $this->assertGreaterThan(30, $count);
    }

    public function test_reads_denied_writes_and_disabled_notifications_are_silent(): void
    {
        Http::fake();
        config(['restaurant.live' => true]);
        $middleware = new NotifyChanges();
        foreach ([['GET', 200], ['POST', 403], ['DELETE', 422], ['PUT', 500]] as [$method, $status]) {
            $middleware->handle(Request::create('/api/orders', $method), fn () => response('', $status));
        }
        config(['restaurant.live' => false]);
        $middleware->handle(Request::create('/api/orders', 'POST'), fn () => response('', 201));
        Http::assertNothingSent();
    }

    public function test_relay_failure_does_not_fail_a_completed_write(): void
    {
        config(['restaurant.live' => true]);
        Http::fake(['*' => Http::failedConnection()]);
        $result = response('', 204);
        $this->assertSame($result, (new NotifyChanges())->handle(
            Request::create('/api/categories/1', 'DELETE'), fn () => $result
        ));
    }
}
