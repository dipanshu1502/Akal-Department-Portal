<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorChallenge
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $plainTextToken = $request->bearerToken();
        $token = $plainTextToken ? PersonalAccessToken::findToken($plainTextToken) : null;
        $belongsToUser = $token
            && $user
            && $token->tokenable_type === $user->getMorphClass()
            && (int) $token->tokenable_id === (int) $user->getKey();

        if (
            ! $belongsToUser
            || ! in_array('two-factor:challenge', $token->abilities ?? [], true)
            || ($token->expires_at && $token->expires_at->isPast())
        ) {
            return response()->json(['message' => 'The two-factor login challenge is invalid or expired.'], 401);
        }

        return $next($request);
    }
}
