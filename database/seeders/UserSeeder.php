<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Role;
use App\Models\Branch;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $owner   = Role::where('role_name', 'Level 3')->first();
        $manager = Role::where('role_name', 'Level 2')->first();
        $cashier = Role::where('role_name', 'Level 1')->first();

        $libertyBranch   = Branch::where('code', 'LIB')->first();
        $bangkalBranch   = Branch::where('code', 'BNG')->first();
        $catalunanBranch = Branch::where('code', 'CTG')->first();

        // Owner / Admin — Universal All-Branch Access (branch_id = null)
        User::updateOrCreate(
            ['email' => 'admin@gmail.com'],
            [
                'first_name' => 'Admin',
                'last_name'  => 'Owner',
                'password'   => Hash::make('password'),
                'role_id'    => $owner->id,
                'branch_id'  => null,
            ]
        );

        // Managers per Branch
        User::updateOrCreate(
            ['email' => 'manager@libertylpg.com'],
            [
                'first_name' => 'Mark',
                'last_name'  => 'Reyes',
                'password'   => Hash::make('password'),
                'role_id'    => $manager->id,
                'branch_id'  => $libertyBranch?->id ?? 1,
            ]
        );

        User::updateOrCreate(
            ['email' => 'manager.bangkal@libertylpg.com'],
            [
                'first_name' => 'Elena',
                'last_name'  => 'Cruz',
                'password'   => Hash::make('password'),
                'role_id'    => $manager->id,
                'branch_id'  => $bangkalBranch?->id ?? 2,
            ]
        );

        User::updateOrCreate(
            ['email' => 'manager.catalunan@libertylpg.com'],
            [
                'first_name' => 'Paolo',
                'last_name'  => 'Dizon',
                'password'   => Hash::make('password'),
                'role_id'    => $manager->id,
                'branch_id'  => $catalunanBranch?->id ?? 3,
            ]
        );

        // Cashiers per Branch
        User::updateOrCreate(
            ['email' => 'cashier1@libertylpg.com'],
            [
                'first_name' => 'Ana',
                'last_name'  => 'Santos',
                'password'   => Hash::make('password'),
                'role_id'    => $cashier->id,
                'branch_id'  => $libertyBranch?->id ?? 1,
            ]
        );

        User::updateOrCreate(
            ['email' => 'cashier2@libertylpg.com'],
            [
                'first_name' => 'Rico',
                'last_name'  => 'Mendoza',
                'password'   => Hash::make('password'),
                'role_id'    => $cashier->id,
                'branch_id'  => $bangkalBranch?->id ?? 2,
            ]
        );

        User::updateOrCreate(
            ['email' => 'cashier3@libertylpg.com'],
            [
                'first_name' => 'Carla',
                'last_name'  => 'Navarro',
                'password'   => Hash::make('password'),
                'role_id'    => $cashier->id,
                'branch_id'  => $catalunanBranch?->id ?? 3,
            ]
        );
    }
}
