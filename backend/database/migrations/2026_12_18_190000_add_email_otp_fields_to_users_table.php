<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('login_otp_hash')->nullable();
            $table->timestamp('login_otp_expires_at')->nullable();
            $table->unsignedBigInteger('login_otp_challenge_id')->nullable()->index();
            $table->unsignedTinyInteger('login_otp_attempts')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['login_otp_challenge_id']);
            $table->dropColumn([
                'login_otp_hash',
                'login_otp_expires_at',
                'login_otp_challenge_id',
                'login_otp_attempts',
            ]);
        });
    }
};
