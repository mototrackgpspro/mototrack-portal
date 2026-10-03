<?php

use App\Http\Controllers\Frontend\DashboardController;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\TestCase;

class DashboardCacheTest extends TestCase
{
    protected function tearDown(): void
    {
        Cache::clearResolvedInstance('cache');
    }

    private function remember($controller, $callback)
    {
        $method = new ReflectionMethod($controller, 'dashboardRemember');
        $method->setAccessible(true);
        return $method->invoke($controller, 'dashboard:test', 60, $callback);
    }

    public function test_warm_cache_skips_computation(): void
    {
        $store = new class {
            public $values = [];
            public function get($key) { return $this->values[$key] ?? null; }
            public function put($key, $value, $expiry) { $this->values[$key] = $value; }
        };
        Cache::swap(new class($store) {
            private $store;
            public function __construct($store) { $this->store = $store; }
            public function store($name) { return $this->store; }
        });
        $controller = new DashboardController();
        $calls = 0;
        $compute = function () use (&$calls) { $calls++; return ['total' => 15]; };
        $this->assertSame(['total' => 15], $this->remember($controller, $compute));
        $this->assertSame(['total' => 15], $this->remember($controller, $compute));
        $this->assertSame(1, $calls);
    }

    public function test_redis_write_failure_preserves_result_without_recomputing(): void
    {
        Cache::swap(new class {
            public function store($name) { return $this; }
            public function get($key) { return null; }
            public function put($key, $value, $expiry) { throw new RuntimeException('Redis unavailable'); }
        });
        $calls = 0;
        $result = $this->remember(new DashboardController(), function () use (&$calls) {
            $calls++;
            return ['total' => 15];
        });
        $this->assertSame(['total' => 15], $result);
        $this->assertSame(1, $calls);
    }
}
