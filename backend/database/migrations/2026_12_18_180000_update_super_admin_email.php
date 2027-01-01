<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const OLD_EMAIL = 'super@akal.ac.in';
    private const NEW_EMAIL = 'dipanshu150206@gmail.com';

    public function up(): void
    {
        $oldUser = DB::table('users')->where('email', self::OLD_EMAIL)->first();

        if (! $oldUser) {
            return;
        }

        $newEmailInUse = DB::table('users')->where('email', self::NEW_EMAIL)->exists();
        if ($newEmailInUse) {
            throw new \RuntimeException('Cannot update the super-admin email because the new email is already in use.');
        }

        DB::table('users')
            ->where('id', $oldUser->id)
            ->update(['email' => self::NEW_EMAIL]);
    }

    public function down(): void
    {
        $user = DB::table('users')->where('email', self::NEW_EMAIL)->first();

        if (! $user) {
            return;
        }

        $oldEmailInUse = DB::table('users')->where('email', self::OLD_EMAIL)->exists();
        if ($oldEmailInUse) {
            throw new \RuntimeException('Cannot restore the old super-admin email because it is already in use.');
        }

        DB::table('users')
            ->where('id', $user->id)
            ->update(['email' => self::OLD_EMAIL]);
    }
};
