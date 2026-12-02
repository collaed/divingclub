<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            ['name' => 'Public', 'slug' => 'public', 'description' => 'Unauthenticated visitor'],
            ['name' => 'Member', 'slug' => 'member', 'description' => 'Registered club member'],
            ['name' => 'Instructor', 'slug' => 'instructor', 'description' => 'Diving instructor'],
            ['name' => 'Bureau Finance', 'slug' => 'bureau_finance', 'description' => 'Financial administrator'],
            ['name' => 'Bureau Technical', 'slug' => 'bureau_technical', 'description' => 'Equipment administrator'],
            ['name' => 'Bureau Master', 'slug' => 'bureau_master', 'description' => 'Full administrative access'],
        ];

        foreach ($roles as $role) {
            // Role::$table is 'legacy_roles' — spatie/laravel-permission's
            // own migration also creates a (differently shaped) table
            // literally named 'roles', so this app's roles were renamed
            // out of the way rather than sharing that name.
            Role::updateOrCreate(['slug' => $role['slug']], $role);
        }
    }
}
