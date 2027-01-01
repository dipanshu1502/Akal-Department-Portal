<?php

namespace App\Http\Controllers;

use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

class TwoFactorAuthController extends Controller
{
    public function verify(Request $request)
    {
        $payload = $request->validate([
            'code' => ['required', 'regex:/^\d{6}$/'],
        ]);
        $user = $request->user();
        $plainTextToken = $request->bearerToken();
        $challenge = $plainTextToken ? PersonalAccessToken::findToken($plainTextToken) : null;

        if (
            ! $challenge
            || ! $user
            || $challenge->tokenable_type !== $user->getMorphClass()
            || (int) $challenge->tokenable_id !== (int) $user->getKey()
            || (int) $user->login_otp_challenge_id !== (int) $challenge->id
            || ! $user->login_otp_hash
            || ! $user->login_otp_expires_at
            || $user->login_otp_expires_at->isPast()
        ) {
            $challenge?->delete();

            return response()->json([
                'message' => 'The email verification code is invalid or expired. Sign in again to get a new code.',
            ], 401);
        }

        if ($user->login_otp_attempts >= 5) {
            $challenge->delete();
            $this->clearOtp($user);

            return response()->json([
                'message' => 'Too many incorrect codes. Sign in again to receive a new code.',
            ], 429);
        }

        if (! Hash::check($payload['code'], $user->login_otp_hash)) {
            $user->login_otp_attempts++;
            $user->save();

            if ($user->login_otp_attempts >= 5) {
                $challenge->delete();
                $this->clearOtp($user);

                return response()->json([
                    'message' => 'Too many incorrect codes. Sign in again to receive a new code.',
                ], 429);
            }

            return response()->json(['message' => 'The email verification code is incorrect.'], 422);
        }

        $challenge->delete();
        $this->clearOtp($user);
        $token = $user->createToken('akal-portal', ['*', 'two-factor:verified'])->plainTextToken;

        return response()->json([
            'message' => 'Email verification complete. You are signed in.',
            'data' => [
                'user' => $user->load('departments'),
                'token' => $token,
            ],
        ]);
    }

    private function clearOtp(User $user): void
    {
        $user->forceFill([
            'login_otp_hash' => null,
            'login_otp_expires_at' => null,
            'login_otp_challenge_id' => null,
            'login_otp_attempts' => 0,
        ])->save();
    }
}
