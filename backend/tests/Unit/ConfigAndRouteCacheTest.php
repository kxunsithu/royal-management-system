<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ConfigAndRouteCacheTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->artisan('optimize:clear')->assertSuccessful();
        parent::tearDown();
    }

    public function test_config_and_route_caches_build_and_clear_cleanly(): void
    {
        $this->artisan('config:cache')->assertSuccessful();
        $this->assertFileExists($this->app->getCachedConfigPath());
        $cachedConfig = require $this->app->getCachedConfigPath();
        $this->assertIsArray($cachedConfig);
        $this->assertArrayHasKey('database', $cachedConfig);

        $this->artisan('route:cache')->assertSuccessful();
        $this->assertFileExists($this->app->getCachedRoutesPath());
        $this->assertStringContainsString('setCompiledRoutes', file_get_contents($this->app->getCachedRoutesPath()));
        $this->assertGreaterThan(140, collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/'))
            ->count());
        $this->assertGreaterThan(140, collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/'))
            ->count());
    }
}
