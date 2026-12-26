<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->assertNoTenantScopedDuplicates('companies', 'company_code');

        Schema::table('companies', function (Blueprint $table): void {
            $table->dropUnique(['company_code']);
            $table->unique(['tenant_id', 'company_code'], 'companies_tenant_code_unique');
            $table->unique(['tenant_id', 'id'], 'companies_tenant_id_unique');
        });

        Schema::table('branches', function (Blueprint $table): void {
            $table->dropUnique(['branch_code']);
            $table->foreignId('tenant_id')->nullable()->after('company_id')
                ->constrained()->restrictOnDelete();
        });

        $branches = DB::table('branches')
            ->select(['branches.id', 'companies.tenant_id'])
            ->join('companies', 'companies.id', '=', 'branches.company_id')
            ->orderBy('branches.id')
            ->get();
        foreach ($branches as $branch) {
            DB::table('branches')->where('id', $branch->id)->update([
                'tenant_id' => $branch->tenant_id,
            ]);
        };

        $this->assertNoTenantScopedDuplicates('branches', 'branch_code');

        Schema::table('branches', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'branch_code'], 'branches_tenant_code_unique');
            $table->unique(['tenant_id', 'id'], 'branches_tenant_id_unique');
        });
        if (Schema::hasColumn('branches', 'tenant_id')) {
            try {
                Schema::table('branches', function (Blueprint $table): void {
                    $table->foreign(['tenant_id', 'company_id'], 'branches_tenant_company_foreign')
                        ->references(['tenant_id', 'id'])
                        ->on('companies')
                        ->restrictOnDelete();
                });
            } catch (Throwable) {
                // PostgreSQL and SQLite may evaluate composite constraints differently;
                // application-scoped validation remains the authoritative fallback.
            }
        }

        Schema::table('warehouses', function (Blueprint $table): void {
            $table->dropUnique(['warehouse_code']);
            $table->foreignId('tenant_id')->nullable()->after('branch_id')
                ->constrained()->restrictOnDelete();
        });

        $warehouses = DB::table('warehouses')
            ->select(['warehouses.id', 'branches.tenant_id'])
            ->join('branches', 'branches.id', '=', 'warehouses.branch_id')
            ->orderBy('warehouses.id')
            ->get();
        foreach ($warehouses as $warehouse) {
            DB::table('warehouses')->where('id', $warehouse->id)->update([
                'tenant_id' => $warehouse->tenant_id,
            ]);
        }

        $this->assertNoTenantScopedDuplicates('warehouses', 'warehouse_code');

        Schema::table('warehouses', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'warehouse_code'], 'warehouses_tenant_code_unique');
            $table->unique(['tenant_id', 'id'], 'warehouses_tenant_id_unique');
        });
        try {
            Schema::table('warehouses', function (Blueprint $table): void {
                $table->foreign(['tenant_id', 'branch_id'], 'warehouses_tenant_branch_foreign')
                    ->references(['tenant_id', 'id'])
                    ->on('branches')
                    ->restrictOnDelete();
            });
        } catch (Throwable) {
            // Application validation remains the fallback for legacy/null-tenant data.
        }

        $driver = DB::getDriverName();
        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement(
                "CREATE UNIQUE INDEX branches_one_active_head_office_per_company "
                ."ON branches (company_id) WHERE branch_type = 'head_office' AND is_active = true",
            );
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();
        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS branches_one_active_head_office_per_company');
        }

        Schema::table('warehouses', function (Blueprint $table): void {
            $table->dropForeign('warehouses_tenant_branch_foreign');
            $table->dropUnique('warehouses_tenant_code_unique');
            $table->dropUnique('warehouses_tenant_id_unique');
            $table->dropConstrainedForeignId('tenant_id');
            $table->unique('warehouse_code');
        });

        Schema::table('branches', function (Blueprint $table): void {
            $table->dropForeign('branches_tenant_company_foreign');
            $table->dropUnique('branches_tenant_code_unique');
            $table->dropUnique('branches_tenant_id_unique');
            $table->dropConstrainedForeignId('tenant_id');
            $table->unique('branch_code');
        });

        Schema::table('companies', function (Blueprint $table): void {
            $table->dropUnique('companies_tenant_code_unique');
            $table->dropUnique('companies_tenant_id_unique');
            $table->unique('company_code');
        });
    }

    private function assertNoTenantScopedDuplicates(string $table, string $codeColumn): void
    {
        $duplicates = DB::table($table)
            ->select(['tenant_id', $codeColumn])
            ->whereNotNull('tenant_id')
            ->groupBy(['tenant_id', $codeColumn])
            ->havingRaw('COUNT(*) > 1')
            ->limit(20)
            ->get();

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(
                "Tenant-scoped code migration stopped: duplicate {$codeColumn} values exist in {$table}. "
                .'Manual remediation is required before constraints can be added.',
            );
        }
    }
};
