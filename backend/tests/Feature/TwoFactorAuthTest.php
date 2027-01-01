<?php

namespace Tests\Feature;

use App\Mail\AdminLoginOtpMail;
use App\Mail\AdminPasswordResetOtpMail;
use App\User;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TwoFactorAuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate:fresh', ['--force' => true]);
    }

    public function test_admin_must_verify_the_emailed_code_before_receiving_an_admin_token(): void
    {
        Mail::fake();
        config(['two_factor.local_admin_otp_bypass' => true]);
        $admin = $this->makeUser('department_admin');

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $admin->email,
            'password' => 'password123',
        ])->assertOk()
            ->assertJsonPath('data.requires_two_factor', true)
            ->assertJsonMissingPath('data.token');

        $code = null;
        Mail::assertSent(AdminLoginOtpMail::class, function (AdminLoginOtpMail $mail) use ($admin, &$code) {
            $code = $mail->code;

            return $mail->hasTo($admin->email);
        });
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertTrue(Hash::check($code, $admin->fresh()->login_otp_hash));

        $challenge = $login->json('data.challenge_token');
        $this->withToken($challenge)
            ->getJson('/api/v1/admin/me')
            ->assertForbidden();

        $wrongCode = $code === '000000' ? '000001' : '000000';
        $this->withToken($challenge)
            ->postJson('/api/v1/auth/two-factor/verify', ['code' => $wrongCode])
            ->assertUnprocessable();
        $this->assertSame(1, $admin->fresh()->login_otp_attempts);

        $verified = $this->withToken($challenge)
            ->postJson('/api/v1/auth/two-factor/verify', ['code' => $code])
            ->assertOk()
            ->assertJsonMissingPath('data.recovery_codes');

        $this->assertNull($admin->fresh()->login_otp_hash);
        $this->assertContains('two-factor:verified', $admin->tokens()->latest('id')->firstOrFail()->abilities);
        $this->withToken($verified->json('data.token'))
            ->getJson('/api/v1/admin/me')
            ->assertOk();
    }

    public function test_local_admin_otp_bypass_skips_email_challenge_when_explicitly_enabled(): void
    {
        Mail::fake();
        $this->app->detectEnvironment(static fn () => 'local');
        config(['two_factor.local_admin_otp_bypass' => true]);
        $admin = $this->makeUser('department_admin');

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $admin->email,
            'password' => 'password123',
        ])->assertOk()
            ->assertJsonMissingPath('data.requires_two_factor')
            ->assertJsonStructure(['data' => ['token', 'user']]);

        $this->assertContains('two-factor:verified', $admin->tokens()->latest('id')->firstOrFail()->abilities);
        $this->withToken($login->json('data.token'))
            ->getJson('/api/v1/admin/me')
            ->assertOk();

        Mail::assertNothingSent();
    }

    public function test_email_code_expires_and_cannot_be_used_with_an_older_login_challenge(): void
    {
        Mail::fake();
        $admin = $this->makeUser('super_admin');

        $firstLogin = $this->postJson('/api/v1/auth/login', [
            'email' => $admin->email,
            'password' => 'password123',
        ])->assertOk();

        $secondLogin = $this->postJson('/api/v1/auth/login', [
            'email' => $admin->email,
            'password' => 'password123',
        ])->assertOk();

        $codes = [];
        Mail::assertSent(AdminLoginOtpMail::class, function (AdminLoginOtpMail $mail) use (&$codes) {
            $codes[] = $mail->code;
            return true;
        });

        $this->withToken($firstLogin->json('data.challenge_token'))
            ->postJson('/api/v1/auth/two-factor/verify', ['code' => $codes[0]])
            ->assertUnauthorized();

        $admin->forceFill(['login_otp_expires_at' => now()->subMinute()])->save();
        $this->withToken($secondLogin->json('data.challenge_token'))
            ->postJson('/api/v1/auth/two-factor/verify', ['code' => $codes[1]])
            ->assertUnauthorized();
    }

    public function test_admin_can_reset_password_with_emailed_code(): void
    {
        Mail::fake();
        $admin = $this->makeUser('department_admin');

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => $admin->email,
        ])->assertOk();

        $code = null;
        Mail::assertSent(AdminPasswordResetOtpMail::class, function (AdminPasswordResetOtpMail $mail) use ($admin, &$code) {
            $code = $mail->code;

            return $mail->hasTo($admin->email);
        });

        $this->assertTrue(Hash::check($code, $admin->fresh()->password_reset_otp_hash));

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $admin->email,
            'code' => $code,
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewPassword123', $admin->fresh()->password));
        $this->assertNull($admin->fresh()->password_reset_otp_hash);
    }

    public function test_non_admin_accounts_do_not_require_email_otp(): void
    {
        Mail::fake();
        $user = $this->makeUser('viewer');

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertOk()
            ->assertJsonPath('data.user.role', 'viewer')
            ->assertJsonStructure(['data' => ['token']])
            ->assertJsonMissingPath('data.requires_two_factor');

        Mail::assertNothingSent();
    }

    public function test_user_seeder_updates_existing_super_admin_email(): void
    {
        $admin = $this->makeUser('super_admin');
        $admin->forceFill(['email' => 'super@akal.ac.in'])->save();

        $this->app->make(UserSeeder::class)->run();

        $admin->refresh();
        $this->assertSame('dipanshu150206@gmail.com', $admin->email);
        $this->assertSame(1, User::where('role', 'super_admin')->count());
    }

    private function makeUser(string $role): User
    {
        return User::create([
            'name' => ucfirst(str_replace('_', ' ', $role)),
            'email' => "{$role}@example.test",
            'password' => Hash::make('password123'),
            'role' => $role,
        ]);
    }
}
