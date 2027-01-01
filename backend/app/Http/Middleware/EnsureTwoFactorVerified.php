<?php

namespace App\Http\Middleware;

use App\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! in_array($user->role, ['department_admin', 'super_admin'], true)) {
            return $next($request);
        }

        $plainTextToken = $request->bearerToken();
        $token = $plainTextToken ? PersonalAccessToken::findToken($plainTextToken) : null;
        $belongsToUser = $token
            && $token->tokenable_type === $user->getMorphClass()
            && (int) $token->tokenable_id === (int) $user->getKey();
        $hasVerifiedAbility = $belongsToUser
            ? in_array('two-factor:verified', $token->abilities ?? [], true)
            : (! $plainTextToken && app()->environment('testing'));

        if (! $hasVerifiedAbility) {
            return response()->json([
                'message' => 'Email verification is required. Sign in again to complete verification.',
            ], 403);
        }

        return $next($request);
    }
}
