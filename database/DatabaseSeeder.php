<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Create default admin user
        User::updateOrCreate(
            ['email' => 'admin@company.com'],
            [
                'name'        => 'Admin User',
                'email'       => 'admin@company.com',
                'phone'       => '9876543210',
                'password'    => Hash::make('Admin@123'),
                'designation' => 'Administrator',
                'is_active'   => true,
            ]
        );

        $this->command->info('✅ Default admin created: admin@company.com / Admin@123');
    }
}
