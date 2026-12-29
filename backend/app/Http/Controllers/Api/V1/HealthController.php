<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    public function index()
    {
        $checks = [];
        $healthy = true;

        try {
            DB::select('select 1');
            $checks['database'] = 'ok';
        } catch (Throwable) {
            $checks['database'] = 'unavailable';
            $healthy = false;
        }

        try {
            Cache::put('health:check', 'ok', 10);
            $cacheOk = Cache::get('health:check') === 'ok';
            $checks['cache'] = $cacheOk ? 'ok' : 'unavailable';
            $healthy = $healthy && $cacheOk;
        } catch (Throwable) {
            $checks['cache'] = 'unavailable';
            $healthy = false;
        }

        return ApiResponse::success(
            ['status' => $healthy ? 'ok' : 'degraded', 'checks' => $checks, 'api_version' => 'v1'],
            $healthy ? 'Royal Management System API is running.' : 'One or more API dependencies are unavailable.',
            $healthy ? 200 : 503,
        );
    }
}
