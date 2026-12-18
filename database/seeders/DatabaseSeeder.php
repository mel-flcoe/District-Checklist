<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        School::query()->firstOrCreate(
            ['code' => 'DEMO'],
            [
                'name' => 'Demo Elementary',
                'is_active' => true,
                'sort_order' => 1,
            ]
        );

        $roles = [
            [
                'name' => 'Completer',
                'scope' => 'school',
                'can_complete_own' => true,
                'can_view_school_status' => false,
                'can_create_school_tasks' => false,
            ],
            [
                'name' => 'School Viewer',
                'scope' => 'school',
                'can_complete_own' => true,
                'can_view_school_status' => true,
                'can_create_school_tasks' => false,
            ],
            [
                'name' => 'School Task Creator',
                'scope' => 'school',
                'can_complete_own' => true,
                'can_view_school_status' => true,
                'can_create_school_tasks' => true,
            ],
            [
                'name' => 'District Finance',
                'scope' => 'district',
                'can_complete_own' => true,
                'can_view_school_status' => false,
                'can_create_school_tasks' => false,
            ],
        ];

        foreach ($roles as $role) {
            Role::query()->firstOrCreate(
                ['name' => $role['name']],
                $role + ['is_active' => true, 'description' => null]
            );
        }

        User::query()->firstOrCreate(
            ['email' => 'district.manager@example.com'],
            [
                'first_name' => 'District',
                'last_name' => 'Manager',
                'display_name' => 'District Manager',
                'title' => null,
                'is_disabled' => false,
                'is_district_manager' => true,
                'is_district_admin' => true,
                'is_district_view' => false,
            ]
        );

        User::query()->firstOrCreate(
            ['email' => 'district.view@example.com'],
            [
                'first_name' => 'District',
                'last_name' => 'Viewer',
                'display_name' => 'District Viewer',
                'title' => null,
                'is_disabled' => false,
                'is_district_manager' => false,
                'is_district_admin' => false,
                'is_district_view' => true,
            ]
        );
    }
}
