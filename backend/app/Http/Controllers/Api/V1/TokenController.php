<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Audit\ActivityLogService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class TokenController extends Controller
{
    public function __construct(private readonly ActivityLogService $audit) {}

    public function index(Request $request)
    {
        $tokens = $request->user()->tokens()
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->latest()
            ->get()
            ->map(fn (PersonalAccessToken $token) => [
                'id' => $token->getKey(),
                'name' => $token->name,
                'abilities' => $token->abilities,
                'last_used_at' => $token->last_used_at,
                'expires_at' => $token->expires_at,
                'created_at' => $token->created_at,
            ])->values();

        return ApiResponse::success($tokens, 'Active tokens retrieved successfully.');
    }

    public function destroy(Request $request, string $token)
    {
        $model = config('sanctum.personal_access_token_model', PersonalAccessToken::class);
        $accessToken = $model::query()->findOrFail($token);
        if ((string) $accessToken->tokenable_id !== (string) $request->user()->getAuthIdentifier()
            || $accessToken->tokenable_type !== $request->user()->getMorphClass()) {
            throw new AccessDeniedHttpException('Forbidden.');
        }

        $metadata = ['token_id' => $accessToken->getKey(), 'token_name' => $accessToken->name];
        $accessToken->delete();
        $this->audit->log($request->user()?->id, 'auth_tokens.revoke', 'auth_tokens', null, null, $metadata, $request);

        return ApiResponse::success(null, 'Token revoked successfully.');
    }
}
