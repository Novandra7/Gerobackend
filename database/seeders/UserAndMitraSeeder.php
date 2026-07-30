<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\UserAddress;
use App\Models\MitraProfile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserAndMitraSeeder extends Seeder
{
    public function run(): void
    {
        // End users (pelanggan)
        $endUsers = [
            [
                'email' => 'daffa@gmail.com',
                'password' => 'password123',
                'name' => 'User Daffa',
                'profile_picture' => 'assets/img_friend1.png',
                'phone' => '081234567890',
                'points_cache' => 50,
                'created_at' => '2024-01-15',
                'address' => [
                    'label' => 'Rumah',
                    'address' => 'Jl. Merdeka No. 1, Jakarta',
                    'latitude' => -6.17511000,
                    'longitude' => 106.82713000,
                    'subscription_status' => 'active',
                    'is_default' => true,
                    'is_verified' => true,
                ],
            ],
            [
                'email' => 'sansan@gmail.com',
                'password' => 'password456',
                'name' => 'Jane San',
                'profile_picture' => 'assets/img_friend2.png',
                'phone' => '087654321098',
                'points_cache' => 125,
                'created_at' => '2024-02-20',
                'address' => [
                    'label' => 'Rumah',
                    'address' => 'Jl. Raudah Gg. 2, Samarinda',
                    'latitude' => -0.4976824844844564,
                    'longitude' => 117.13140044579544,
                    'subscription_status' => 'active',
                    'is_default' => true,
                    'is_verified' => true,
                ],
            ],
            [
                'email' => 'wahyuh@gmail.com',
                'password' => 'password789',
                'name' => 'Lionel Wahyu',
                'profile_picture' => 'assets/img_friend3.png',
                'phone' => '089876543210',
                'points_cache' => 75,
                'created_at' => '2024-03-10',
                'address' => [
                    'label' => 'Rumah',
                    'address' => 'Jl. Thamrin No. 3, Surabaya',
                    'latitude' => -7.25741000,
                    'longitude' => 112.75209000,
                    'subscription_status' => 'active',
                    'is_default' => true,
                    'is_verified' => true,
                ],
            ],
        ];

        foreach ($endUsers as $u) {
            $addressData = $u['address'];
            unset($u['address']);

            $user = User::updateOrCreate(
                ['email' => $u['email']],
                [
                    'name' => $u['name'],
                    'password' => Hash::make($u['password']),
                    'role' => 'end_user',
                    'profile_picture' => $u['profile_picture'],
                    'phone' => $u['phone'],
                    'points_cache' => $u['points_cache'],
                    'email_verified_at' => now(),
                ]
            );

            UserAddress::updateOrCreate(
                ['user_id' => $user->id, 'is_default' => true],
                $addressData
            );
        }

        // Mitras (petugas/driver)
        $mitras = [
            [
                'email' => 'driver.jakarta@gerobaks.com',
                'password' => 'mitra123',
                'name' => 'Ahmad Kurniawan',
                'profile_picture' => 'assets/img_friend4.png',
                'phone' => '081345678901',
                'created_at' => '2023-06-15',
                'mitra' => [
                    'employee_id' => 'DRV-JKT-001',
                    'vehicle_type' => 'Truck Sampah',
                    'vehicle_plate' => 'B 1234 ABC',
                    'work_area' => 'Jakarta Pusat',
                    'status' => 'active',
                    'rating_cache' => 4.8,
                    'total_collections_cache' => 1250,
                ],
            ],
            [
                'email' => 'driver.bandung@gerobaks.com',
                'password' => 'mitra123',
                'name' => 'Budi Santoso',
                'profile_picture' => 'assets/img_friend1.png',
                'phone' => '081456789012',
                'created_at' => '2023-08-20',
                'mitra' => [
                    'employee_id' => 'DRV-BDG-002',
                    'vehicle_type' => 'Truck Sampah',
                    'vehicle_plate' => 'D 5678 EFG',
                    'work_area' => 'Bandung Utara',
                    'status' => 'active',
                    'rating_cache' => 4.9,
                    'total_collections_cache' => 980,
                ],
            ],
            [
                'email' => 'supervisor.surabaya@gerobaks.com',
                'password' => 'mitra123',
                'name' => 'Siti Nurhaliza',
                'profile_picture' => 'assets/img_friend2.png',
                'phone' => '081567890123',
                'created_at' => '2023-09-10',
                'mitra' => [
                    'employee_id' => 'SPV-SBY-003',
                    'vehicle_type' => 'Motor Supervisor',
                    'vehicle_plate' => 'L 9012 HIJ',
                    'work_area' => 'Surabaya Timur',
                    'status' => 'active',
                    'rating_cache' => 4.7,
                    'total_collections_cache' => 750,
                ],
            ],
        ];

        foreach ($mitras as $m) {
            $mitraData = $m['mitra'];
            unset($m['mitra']);

            $user = User::updateOrCreate(
                ['email' => $m['email']],
                [
                    'name' => $m['name'],
                    'password' => Hash::make($m['password']),
                    'role' => 'mitra',
                    'profile_picture' => $m['profile_picture'],
                    'phone' => $m['phone'],
                    'email_verified_at' => now(),
                ]
            );

            MitraProfile::updateOrCreate(
                ['user_id' => $user->id],
                $mitraData
            );
        }
    }
}