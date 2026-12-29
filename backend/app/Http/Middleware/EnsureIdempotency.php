<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class EnsureIdempotency
{
    private const METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];
    private const TTL_SECONDS = 86400;

    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->method(), self::METHODS, true)) {
            return $next($request);
        }

        $key = trim((string) $request->header('Idempotency-Key', ''));
        if ($key === '') {
            return $next($request);
        }

        if (! preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $key)) {
            return response()->json([
                'success' => false,
                'message' => 'Idempotency-Key must be 1-128 characters using letters, numbers, dots, underscores, colons or hyphens.',
            ], 400);
        }

        $cacheKey = 'idempotency:' . sha1(implode('|', [
            $request->user()?->id ?? 'guest',
            $request->method(),
            $request->path(),
            $key,
        ]));

        $lock = Cache::lock($cacheKey . ':lock', 15);
        if (! $lock->block(5)) {
            return response()->json([
                'success' => false,
                'message' => 'A request with this Idempotency-Key is already in progress.',
            ], 409);
        }

        try {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                $replay = response($cached['content'], (int) $cached['status']);
                foreach ($cached['headers'] as $name => $values) {
                    $replay->headers->set($name, $values);
                }
                $replay->headers->set('X-Idempotent-Replay', 'true');
                return $replay;
            }

            $response = $next($request);
            if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
                $headers = $response->headers->all();
                unset($headers['content-length']);
                Cache::put($cacheKey, [
                    'status' => $response->getStatusCode(),
                    'content' => $response->getContent(),
                    'headers' => $headers,
                ], now()->addSeconds(self::TTL_SECONDS));
            }

            return $response;
        } finally {
            $lock->release();
        }
    }
}
