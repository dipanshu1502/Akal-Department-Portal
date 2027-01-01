<?php

namespace Database\Seeders;

use App\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $oldSuperAdmin = User::where('email', 'super@akal.ac.in')->first();
            $newSuperAdmin = User::where('email', 'dipanshu150206@gmail.com')->first();

            if ($newSuperAdmin && $newSuperAdmin->role !== 'super_admin') {
                throw new RuntimeException('The new super-admin email is already assigned to a different role.');
            }

            if ($oldSuperAdmin && $newSuperAdmin && $oldSuperAdmin->isNot($newSuperAdmin)) {
                throw new RuntimeException('Both old and new super-admin accounts exist; resolve the duplicate before seeding.');
            }

            $superAdmin = $oldSuperAdmin ?? $newSuperAdmin ?? new User();
            $superAdmin->fill([
                'name' => 'Super Admin',
                'email' => 'dipanshu150206@gmail.com',
                'password' => Hash::make('Akal@123'),
                'role' => 'super_admin',
            ])->save();
        });

        User::updateOrCreate(
            ['email' => 'deptadmin@akal.ac.in'],
            [
                'name' => 'Department Admin',
                'password' => Hash::make('Akal@123'),
                'role' => 'department_admin',
            ]
        );
    }
}
