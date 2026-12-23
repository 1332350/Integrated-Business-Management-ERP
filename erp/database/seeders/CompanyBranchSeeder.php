<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;
use RuntimeException;

class CompanyBranchSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::query()->first();

        if (! $company) {
            throw new RuntimeException('Create a company profile before seeding initial branches and warehouses.');
        }

        $headOffice = $company->branches()->firstOrCreate(
            ['branch_code' => 'HO'],
            [
                'branch_name' => 'Head Office',
                'branch_type' => 'head_office',
                'is_active' => true,
            ],
        );

        $company->branches()->firstOrCreate(
            ['branch_code' => 'SHOP01'],
            [
                'branch_name' => 'Shop 01',
                'branch_type' => 'retail_shop',
                'is_active' => true,
            ],
        );

        $company->branches()->firstOrCreate(
            ['branch_code' => 'SHOP02'],
            [
                'branch_name' => 'Shop 02',
                'branch_type' => 'retail_shop',
                'is_active' => true,
            ],
        );

        Warehouse::query()->firstOrCreate(
            ['warehouse_code' => 'WH01'],
            [
                'warehouse_name' => 'Central Warehouse',
                'branch_id' => $headOffice->id,
                'is_active' => true,
            ],
        );
    }
}
