<?php

use App\Http\Controllers\Frontend\DistanceReportController;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\TestCase;

class DistanceReportCacheTest extends TestCase
{
    protected function tearDown(): void
    {
        Cache::clearResolvedInstance('cache');
    }

    private function remember($controller, $callback)
    {
        $method = new ReflectionMethod($controller, 'rememberReportData');
        $method->setAccessible(true);
        return $method->invoke($controller, 'distance-report:test', 60, $callback);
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
        $controller = new DistanceReportController();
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
        $result = $this->remember(new DistanceReportController(), function () use (&$calls) {
            $calls++;
            return ['total' => 15];
        });
        $this->assertSame(['total' => 15], $result);
        $this->assertSame(1, $calls);
    }

    public function test_redis_read_failure_falls_back_and_skips_further_redis_calls(): void
    {
        $store = new class {
            public $reads = 0;
            public function store($name) { return $this; }
            public function get($key) { $this->reads++; throw new RuntimeException('Redis unavailable'); }
        };
        Cache::swap($store);
        $controller = new DistanceReportController();
        $compute = function () { return ['rows' => [], 'summary' => ['vehicles' => 0]]; };
        $this->assertSame($compute(), $this->remember($controller, $compute));
        $this->assertSame($compute(), $this->remember($controller, $compute));
        $this->assertSame(1, $store->reads);
    }

    public function test_unsuccessful_address_is_not_cached(): void
    {
        $store = new class {
            public $writes = 0;
            public function store($name) { return $this; }
            public function get($key) { return null; }
            public function put($key, $value, $expiry) { $this->writes++; }
        };
        Cache::swap($store);
        $this->assertNull($this->remember(new DistanceReportController(), function () { return null; }));
        $this->assertSame(0, $store->writes);
    }
}

