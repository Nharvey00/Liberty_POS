<?php

namespace Database\Seeders;

use App\Models\Branch;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BranchSeeder extends Seeder
{
    public function run(): void
    {
        $branches = [
            [
                'id'             => 1,
                'name'           => 'Liberty Branch',
                'code'           => 'LIB',
                'address'        => 'Liberty Main Hub, Davao City',
                'contact_number' => '0917-100-0001',
            ],
            [
                'id'             => 2,
                'name'           => 'Bangkal Branch',
                'code'           => 'BNG',
                'address'        => 'McArthur Highway, Bangkal, Davao City',
                'contact_number' => '0917-100-0002',
            ],
            [
                'id'             => 3,
                'name'           => 'Catalunan Grande Branch',
                'code'           => 'CTG',
                'address'        => 'Catalunan Grande Road, Talomo, Davao City',
                'contact_number' => '0917-100-0003',
            ],
        ];

        foreach ($branches as $data) {
            Branch::updateOrCreate(
                ['code' => $data['code']],
                [
                    'id'             => $data['id'],
                    'name'           => $data['name'],
                    'address'        => $data['address'],
                    'contact_number' => $data['contact_number'],
                    'is_active'      => true,
                ]
            );
        }

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("SELECT setval(pg_get_serial_sequence('branches', 'id'), COALESCE((SELECT MAX(id) FROM branches), 1), true)");
        }
    }
}
