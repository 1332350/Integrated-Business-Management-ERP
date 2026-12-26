<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Company;
use App\Models\DocumentNumberSequence;
use App\Models\FinancialSetting;
use App\Models\IssuedDocumentNumber;
use App\Models\SystemSetting;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SystemConfigurationService
{
    public function setting(Tenant $tenant, Company $company, ?Branch $branch, string $scope, string $key): ?array
    {
        $setting = SystemSetting::query()
            ->where('tenant_id', $tenant->id)
            ->where('company_id', $company->id)
            ->where('scope', $scope)
            ->where('branch_id', $branch?->id)
            ->where('key', $key)
            ->first();

        return $setting?->value;
    }

    public function updateSetting(
        Tenant $tenant,
        Company $company,
        ?Branch $branch,
        string $scope,
        string $key,
        array $value,
    ): SystemSetting {
        $setting = SystemSetting::query()
            ->where('tenant_id', $tenant->id)
            ->where('company_id', $company->id)
            ->where('scope', $scope)
            ->where('branch_id', $branch?->id)
            ->where('key', $key)
            ->lockForUpdate()
            ->first();

        if ($setting?->is_locked) {
            throw ValidationException::withMessages([$key => 'This setting is locked and cannot be changed.']);
        }

        return SystemSetting::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'company_id' => $company->id,
                'branch_id' => $branch?->id,
                'scope' => $scope,
                'key' => $key,
            ],
            ['value' => $value],
        );
    }

    public function previewDocumentNumber(DocumentNumberSequence $sequence, ?string $periodKey = null): string
    {
        $period = $periodKey ?? $this->periodKey($sequence);
        $next = $period === $sequence->period_key
            ? (int) $sequence->last_number + 1
            : 1;

        return $this->formatNumber(
            $sequence,
            $period,
            $next,
        );
    }

    public function allocateDocumentNumber(DocumentNumberSequence $sequence): string
    {
        return DB::transaction(function () use ($sequence): string {
            $locked = DocumentNumberSequence::query()
                ->whereKey($sequence->id)
                ->lockForUpdate()
                ->firstOrFail();
            $periodKey = $this->periodKey($locked);
            $next = $periodKey === $locked->period_key
                ? (int) $locked->last_number + 1
                : 1;

            $documentNumber = $this->formatNumber($locked, $periodKey, $next);
            $locked->forceFill([
                'period_key' => $periodKey,
                'last_number' => $next,
            ])->save();

            IssuedDocumentNumber::query()->create([
                'tenant_id' => $locked->tenant_id,
                'company_id' => $locked->company_id,
                'branch_id' => $locked->branch_id,
                'document_type' => $locked->document_type,
                'period_key' => $periodKey,
                'sequence_number' => $next,
                'document_number' => $documentNumber,
            ]);

            return $documentNumber;
        });
    }

    private function periodKey(DocumentNumberSequence $sequence): string
    {
        if ($sequence->reset_policy === 'yearly') {
            $year = now()->year;
            if ($sequence->use_financial_year && $sequence->reset_policy !== 'never') {
                $month = (int) now()->format('n');
                $financial = FinancialSetting::query()
                    ->where('tenant_id', $sequence->tenant_id)
                    ->where('company_id', $sequence->company_id)
                    ->first();
                $startMonth = (int) ($financial?->financial_year_start_month ?? 1);
                $year = $month >= $startMonth ? $year : $year - 1;
            }

            return (string) $year;
        }

        if ($sequence->reset_policy === 'monthly') {
            return now()->format('Y-m');
        }

        return 'never';
    }

    private function formatNumber(DocumentNumberSequence $sequence, string $periodKey, int $number): string
    {
        $parts = [];
        if ($sequence->prefix !== '') {
            $parts[] = $sequence->prefix;
        }
        if ($sequence->use_financial_year) {
            $parts[] = $periodKey;
        }
        $parts[] = str_pad((string) $number, max(1, (int) $sequence->padding), '0', STR_PAD_LEFT);

        return implode($sequence->separator ?: '-', $parts);
    }
}
