<?php

namespace App\Http\Controllers;

use App\Mail\AdminLoginOtpMail;
use App\Mail\AdminPasswordResetOtpMail;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Throwable;

class AuthController extends Controller
{
    public function forgotPassword(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $user = User::where('email', strtolower($payload['email']))
            ->whereIn('role', ['super_admin', 'department_admin'])
            ->first();

        if ($user) {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $user->forceFill([
                'password_reset_otp_hash' => Hash::make($code),
                'password_reset_otp_expires_at' => now()->addMinutes(15),
                'password_reset_attempts' => 0,
            ])->save();

            try {
                Mail::to($user->email)->send(new AdminPasswordResetOtpMail($code));
            } catch (Throwable $exception) {
                $this->clearPasswordResetOtp($user);
                report($exception);

                return response()->json([
                    'message' => 'We could not email the password reset code. Please try again later.',
                ], 503);
            }
        }

        return response()->json([
            'message' => 'If an administrator account exists for this email, a password reset code has been sent.',
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'regex:/^\d{6}$/'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = User::where('email', strtolower($payload['email']))
            ->whereIn('role', ['super_admin', 'department_admin'])
            ->first();

        if (
            ! $user
            || ! $user->password_reset_otp_hash
            || ! $user->password_reset_otp_expires_at
            || $user->password_reset_otp_expires_at->isPast()
        ) {
            return response()->json([
                'message' => 'The password reset code is invalid or expired.',
            ], 422);
        }

        if ((int) $user->password_reset_attempts >= 5) {
            $this->clearPasswordResetOtp($user);

            return response()->json([
                'message' => 'Too many incorrect reset codes. Request a new password reset code.',
            ], 429);
        }

        if (! Hash::check($payload['code'], $user->password_reset_otp_hash)) {
            $user->increment('password_reset_attempts');

            return response()->json([
                'message' => 'The password reset code is incorrect.',
            ], 422);
        }

        $user->forceFill([
            'password' => Hash::make($payload['password']),
        ])->save();
        $user->tokens()->delete();
        $this->clearPasswordResetOtp($user);

        return response()->json([
            'message' => 'Your password has been reset. You can now sign in.',
        ]);
    }

    private function clearPasswordResetOtp(User $user): void
    {
        $user->forceFill([
            'password_reset_otp_hash' => null,
            'password_reset_otp_expires_at' => null,
            'password_reset_attempts' => 0,
        ])->save();
    }

    public function register(Request $request)
    {
        $payload = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', Rule::unique('users')],
            'password' => ['required', 'min:8'],
            'role' => ['nullable', 'string', Rule::in(['super_admin', 'department_admin'])],
        ]);

        $user = User::create([
            'name' => $payload['name'],
            'email' => strtolower($payload['email']),
            'password' => Hash::make($payload['password']),
            'role' => $payload['role'] ?? 'department_admin',
        ]);

        $session = $this->createLoginResponse($user);
        if ($session instanceof JsonResponse) {
            return $session;
        }

        return response()->json([
            'message' => 'User account created successfully.',
            'data' => $session,
        ], 201);
    }

    public function login(Request $request)
    {
        $payload = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', strtolower($payload['email']))->first();

        if (! $user || ! Hash::check($payload['password'], $user->password)) {
            return response()->json([
                'message' => 'Invalid credentials.',
            ], 401);
        }

        $session = $this->createLoginResponse($user);
        if ($session instanceof JsonResponse) {
            return $session;
        }

        return response()->json([
            'message' => 'Logged in successfully.',
            'data' => $session,
        ]);
    }

    public function me(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'data' => [
                'user' => $user->load('departments'),
            ],
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }

    private function createLoginResponse(User $user): array|JsonResponse
    {
        if (in_array($user->role, ['department_admin', 'super_admin'], true)) {
            if (app()->environment('local') && config('two_factor.local_admin_otp_bypass')) {
                return [
                    'user' => $user->load('departments'),
                    'token' => $user->createToken('akal-portal', ['*', 'two-factor:verified'])->plainTextToken,
                ];
            }

            $user->tokens()->where('name', 'two-factor-challenge')->delete();
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $challenge = $user->createToken('two-factor-challenge', ['two-factor:challenge']);
            $challenge->accessToken->forceFill([
                'expires_at' => now()->addMinutes(5),
            ])->save();
            $user->forceFill([
                'login_otp_hash' => Hash::make($code),
                'login_otp_expires_at' => now()->addMinutes(5),
                'login_otp_challenge_id' => $challenge->accessToken->id,
                'login_otp_attempts' => 0,
            ])->save();

            try {
                Mail::to($user->email)->send(new AdminLoginOtpMail($code));
            } catch (Throwable $exception) {
                $challenge->accessToken->delete();
                $user->forceFill([
                    'login_otp_hash' => null,
                    'login_otp_expires_at' => null,
                    'login_otp_challenge_id' => null,
                    'login_otp_attempts' => 0,
                ])->save();
                report($exception);

                return response()->json([
                    'message' => 'We could not email your verification code. Please check the mail server configuration and try again.',
                ], 503);
            }

            return [
                'requires_two_factor' => true,
                'challenge_token' => $challenge->plainTextToken,
                'message' => 'A verification code has been emailed to your account.',
            ];
        }

        return [
            'user' => $user->load('departments'),
            'token' => $user->createToken('akal-portal')->plainTextToken,
        ];
    }
}
