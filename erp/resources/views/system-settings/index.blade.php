@extends('layouts.app')

@section('title', 'System Configuration')

@section('content')
<x-ui.page-header title="System configuration" subtitle="Tenant and company settings, taxes, financial periods, numbering and branch overrides." />

@if (session('number_preview'))
    <div class="alert alert-info">Next document number preview: <strong>{{ session('number_preview') }}</strong>. Preview does not consume a number.</div>
@endif

<div class="card shadow-sm">
    <div class="card-header bg-white">
        <ul class="nav nav-tabs card-header-tabs" role="tablist">
            <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#general" type="button">General</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#financial" type="button">Financial</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tax" type="button">Tax</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#numbering" type="button">Numbering</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#documents" type="button">Documents</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#regional" type="button">Regional</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#branch" type="button">Branch</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#pos" type="button">POS</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#security" type="button">Security</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#quotation-approval" type="button">Quotation Approval</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#sales-order-approval" type="button">Sales Order Approval</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#invoice-approval" type="button">Invoice Approval</button></li>
        </ul>
    </div>
    <div class="card-body">
        <div class="tab-content">
            <div class="tab-pane fade show active" id="general">
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="card h-100"><div class="card-header bg-white fw-semibold">Company profile</div><div class="card-body"><p class="text-body-secondary mb-3">Display name, legal details, logo and contact information are managed in the tenant company profile.</p><a class="btn btn-primary" href="{{ route('tenant.company.edit') }}">Open company profile</a></div></div>
                    </div>
                    <div class="col-md-6">
                        <div class="card h-100"><div class="card-header bg-white fw-semibold">Company status</div><div class="card-body"><dl class="row mb-0"><dt class="col-5">Company</dt><dd class="col-7">{{ $company->name }}</dd><dt class="col-5">Status</dt><dd class="col-7">{{ $company->is_active ? 'Active' : 'Inactive' }}</dd><dt class="col-5">Base currency</dt><dd class="col-7">{{ $financial?->base_currency ?: $company->currency_code ?: 'Not configured' }}</dd></dl></div></div>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="financial">
                <form method="POST" action="{{ route('system-settings.financial.update') }}">
                    @csrf @method('PUT')
                    <div class="row g-3">
                        <div class="col-md-3"><label class="form-label">FY start month</label><input name="financial_year_start_month" type="number" min="1" max="12" value="{{ old('financial_year_start_month', $financial?->financial_year_start_month ?? 1) }}" class="form-control" required></div>
                        <div class="col-md-3"><label class="form-label">FY start day</label><input name="financial_year_start_day" type="number" min="1" max="31" value="{{ old('financial_year_start_day', $financial?->financial_year_start_day ?? 1) }}" class="form-control" required></div>
                        <div class="col-md-3"><label class="form-label">FY end month</label><input name="financial_year_end_month" type="number" min="1" max="12" value="{{ old('financial_year_end_month', $financial?->financial_year_end_month ?? 12) }}" class="form-control" required></div>
                        <div class="col-md-3"><label class="form-label">FY end day</label><input name="financial_year_end_day" type="number" min="1" max="31" value="{{ old('financial_year_end_day', $financial?->financial_year_end_day ?? 31) }}" class="form-control" required></div>
                        <div class="col-md-3"><label class="form-label">Base currency</label><input name="base_currency" value="{{ old('base_currency', $financial?->base_currency ?? $company->currency_code ?? 'USD') }}" class="form-control text-uppercase" maxlength="3" required></div>
                        <div class="col-md-5"><label class="form-label">Supported currencies</label><input name="supported_currencies[]" value="{{ old('supported_currencies.0', $financial?->supported_currencies[0] ?? $company->currency_code ?? 'USD') }}" class="form-control" maxlength="3"></div>
                        <div class="col-md-2"><label class="form-label">Decimal precision</label><input name="decimal_precision" type="number" min="0" max="6" value="{{ old('decimal_precision', $financial?->decimal_precision ?? 2) }}" class="form-control" required></div>
                        <div class="col-md-2"><label class="form-label">Number format</label><select name="number_format" class="form-select"><option value="thousands" @selected(old('number_format', $financial?->number_format) === 'thousands')>Thousands</option><option value="plain" @selected(old('number_format', $financial?->number_format) === 'plain')>Plain</option></select></div>
                        <div class="col-12"><div class="form-check form-switch"><input type="hidden" name="period_lock_enabled" value="0"><input class="form-check-input" type="checkbox" name="period_lock_enabled" value="1" @checked(old('period_lock_enabled', $financial?->period_lock_enabled ?? true))> <label class="form-check-label">Enable financial period locking</label></div></div>
                        <div class="col-12"><button class="btn btn-primary">Save financial settings</button></div>
                    </div>
                </form>
                <hr>
                <h2 class="h5">Financial periods</h2>
                <form method="POST" action="{{ route('system-settings.periods.store') }}" class="row g-3 mb-3">
                    @csrf
                    <div class="col-md-3"><input name="period_code" class="form-control" placeholder="FY2026-Q1" required></div>
                    <div class="col-md-3"><input name="starts_at" type="date" class="form-control" required></div>
                    <div class="col-md-3"><input name="ends_at" type="date" class="form-control" required></div>
                    <div class="col-md-3"><button class="btn btn-outline-primary">Add period</button></div>
                </form>
                <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Period</th><th>Range</th><th>Status</th><th></th></tr></thead><tbody>@forelse($periods as $period)<tr><td>{{ $period->period_code }}</td><td>{{ $period->starts_at->toDateString() }} – {{ $period->ends_at->toDateString() }}</td><td>{!! $period->locked_at ? '<span class="badge text-bg-danger">Locked</span>' : '<span class="badge text-bg-success">Open</span>' !!}</td><td>@unless($period->locked_at)<form method="POST" action="{{ route('system-settings.periods.lock', $period) }}" onsubmit="return confirm('Lock this financial period? Posted transactions in it must not be changed silently.')">@csrf <button class="btn btn-sm btn-outline-danger">Lock</button></form>@endunless</td></tr>@empty<tr><td colspan="4" class="text-body-secondary">No configured periods.</td></tr>@endforelse</tbody></table></div>
            </div>

            <div class="tab-pane fade" id="tax">
                <form method="POST" action="{{ route('system-settings.tax.store') }}" class="row g-3 mb-4">
                    @csrf
                    <div class="col-md-2"><label class="form-label">Code</label><input name="code" class="form-control text-uppercase" maxlength="24" required></div>
                    <div class="col-md-3"><label class="form-label">Name</label><input name="name" class="form-control" maxlength="100" required></div>
                    <div class="col-md-2"><label class="form-label">Rate %</label><input name="rate" type="number" min="0" max="100" step="0.0001" class="form-control" required></div>
                    <div class="col-md-2"><label class="form-label">Method</label><select name="calculation_method" class="form-select"><option value="exclusive">Exclusive</option><option value="inclusive">Inclusive</option><option value="mixed">Mixed</option></select></div>
                    <div class="col-md-3"><label class="form-label">Effective from</label><input name="effective_from" type="date" class="form-control" value="{{ now()->toDateString() }}" required></div>
                    <div class="col-md-3"><label class="form-label">Effective to</label><input name="effective_to" type="date" class="form-control"></div>
                    <div class="col-md-3"><label class="form-label">Tax registration</label><input name="tax_registration_number" class="form-control"></div>
                    <div class="col-md-3"><label class="form-label">Reporting code</label><input name="reporting_code" class="form-control"></div>
                    <div class="col-md-3 d-flex align-items-end"><input type="hidden" name="is_active" value="0"><div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="is_active" value="1" checked><label class="form-check-label">Active</label></div></div>
                    <div class="col-12"><button class="btn btn-primary">Save tax code</button></div>
                </form>
                <div class="table-responsive"><table class="table"><thead><tr><th>Code</th><th>Name</th><th>Rate</th><th>Method</th><th>Effective</th><th>Status</th><th></th></tr></thead><tbody>@forelse($taxCodes as $tax)<tr><td>{{ $tax->code }}</td><td>{{ $tax->name }}</td><td>{{ number_format((float) $tax->rate, 4) }}%</td><td>{{ ucfirst($tax->calculation_method) }}</td><td>{{ $tax->effective_from->toDateString() }} – {{ $tax->effective_to?->toDateString() ?: 'Open' }}</td><td>{{ $tax->is_active ? 'Active' : 'Inactive' }}</td><td><form method="POST" action="{{ route('system-settings.tax.delete', $tax) }}" onsubmit="return confirm('Delete this tax code? Historical posted documents retain their stored tax values.')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete</button></form></td></tr>@empty<tr><td colspan="7" class="text-body-secondary">No tax codes configured.</td></tr>@endforelse</tbody></table></div>
            </div>

            <div class="tab-pane fade" id="numbering">
                <form method="POST" action="{{ route('system-settings.numbering.update') }}" class="row g-3">
                    @csrf @method('PUT')
                    <div class="col-md-3"><label class="form-label">Document type</label><select name="document_type" class="form-select" required>@foreach($documentTypes as $code=>$label)<option value="{{ $code }}">{{ $label }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label">Branch override</label><select name="branch_id" class="form-select"><option value="">Company-wide</option>@foreach($company->branches()->where('is_active', true)->orderBy('branch_name')->get() as $location)<option value="{{ $location->id }}" @selected($branch && $branch->id === $location->id)>{{ $location->branch_code }} · {{ $location->branch_name }}</option>@endforeach</select></div>
                    <div class="col-md-2"><label class="form-label">Prefix</label><input name="prefix" class="form-control" maxlength="24"></div>
                    <div class="col-md-2"><label class="form-label">Padding</label><input name="padding" type="number" min="1" max="12" value="5" class="form-control" required></div>
                    <div class="col-md-2"><label class="form-label">Reset</label><select name="reset_policy" class="form-select"><option value="never">Never</option><option value="yearly">Yearly</option><option value="monthly">Monthly</option></select></div>
                    <div class="col-md-2"><label class="form-label">Separator</label><select name="separator" class="form-select"><option>-</option><option>/</option><option>_</option><option>.</option></select></div>
                    <div class="col-md-3 d-flex align-items-end"><input type="hidden" name="use_financial_year" value="0"><div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="use_financial_year" value="1"><label class="form-check-label">Use financial year segment</label></div></div>
                    <div class="col-12"><button class="btn btn-primary">Save numbering</button></div>
                </form>
                <form method="POST" action="{{ route('system-settings.numbering.preview') }}" class="row g-3 mt-2">
                    @csrf
                    <div class="col-md-4"><select name="document_type" class="form-select" required>@foreach($documentTypes as $code=>$label)<option value="{{ $code }}">{{ $label }}</option>@endforeach</select></div>
                    <div class="col-md-4"><select name="branch_id" class="form-select"><option value="">Company-wide</option>@foreach($company->branches()->where('is_active', true)->get() as $location)<option value="{{ $location->id }}" @selected($branch && $branch->id === $location->id)>{{ $location->branch_name }}</option>@endforeach</select></div>
                    <div class="col-md-4"><button class="btn btn-outline-secondary">Preview only</button></div>
                </form>
                <div class="table-responsive mt-4"><table class="table"><thead><tr><th>Document</th><th>Scope</th><th>Prefix</th><th>Reset</th><th>Last issued</th></tr></thead><tbody>@forelse($sequences as $sequence)<tr><td>{{ $documentTypes[$sequence->document_type] ?? $sequence->document_type }}</td><td>{{ $sequence->branch_id ? 'Branch #'.$sequence->branch_id : 'Company-wide' }}</td><td>{{ $sequence->prefix ?: '—' }}</td><td>{{ ucfirst($sequence->reset_policy) }}</td><td>{{ $sequence->last_number }}</td></tr>@empty<tr><td colspan="5" class="text-body-secondary">No numbering sequences configured.</td></tr>@endforelse</tbody></table></div>
            </div>

            <div class="tab-pane fade" id="documents">
                <form method="POST" action="{{ route('system-settings.documents.update') }}" class="row g-3">@csrf @method('PUT')
                    <div class="col-md-6"><label class="form-label">Document header</label><textarea name="header" class="form-control" rows="3">{{ old('header', $documentSettings['header'] ?? '') }}</textarea></div>
                    <div class="col-md-6"><label class="form-label">Document footer</label><textarea name="footer" class="form-control" rows="3">{{ old('footer', $documentSettings['footer'] ?? '') }}</textarea></div>
                    <div class="col-12"><label class="form-label">Default terms and conditions</label><textarea name="terms" class="form-control" rows="5">{{ old('terms', $documentSettings['terms'] ?? '') }}</textarea></div>
                    <div class="col-md-3"><label class="form-label">PDF paper</label><select name="pdf_paper" class="form-select"><option>A4</option><option>Letter</option><option>A5</option></select></div>
                    <div class="col-md-3"><label class="form-label">Orientation</label><select name="pdf_orientation" class="form-select"><option>portrait</option><option>landscape</option></select></div>
                    <div class="col-md-3"><label class="form-label">Invoice template</label><input name="invoice_template" class="form-control" value="{{ old('invoice_template', $documentSettings['invoice_template'] ?? 'default') }}" required></div>
                    <div class="col-md-3"><label class="form-label">Quotation template</label><input name="quotation_template" class="form-control" value="{{ old('quotation_template', $documentSettings['quotation_template'] ?? 'default') }}" required></div>
                    <div class="col-12"><button class="btn btn-primary">Save document settings</button></div>
                </form>
            </div>

            <div class="tab-pane fade" id="regional">
                <form method="POST" action="{{ route('system-settings.regional.update') }}" class="row g-3">@csrf @method('PUT')
                    <div class="col-md-4"><label class="form-label">Timezone</label><input name="timezone" class="form-control" value="{{ old('timezone', $regional['timezone'] ?? config('app.timezone')) }}" required></div>
                    <div class="col-md-4"><label class="form-label">Date format</label><select name="date_format" class="form-select">@foreach(['Y-m-d','d/m/Y','m/d/Y','d-m-Y'] as $format)<option @selected(($regional['date_format'] ?? 'Y-m-d') === $format)>{{ $format }}</option>@endforeach</select></div>
                    <div class="col-md-4"><label class="form-label">Time format</label><select name="time_format" class="form-select"><option @selected(($regional['time_format'] ?? 'H:i') === 'H:i')>H:i</option><option @selected(($regional['time_format'] ?? 'H:i') === 'h:i A')>h:i A</option></select></div>
                    <div class="col-md-3"><label class="form-label">Number format</label><select name="number_format" class="form-select"><option value="western" @selected(($regional['number_format'] ?? '') === 'western')>Western</option><option value="indian" @selected(($regional['number_format'] ?? '') === 'indian')>Indian</option><option value="comma_dot" @selected(($regional['number_format'] ?? '') === 'comma_dot')>Comma / dot</option><option value="dot_comma" @selected(($regional['number_format'] ?? '') === 'dot_comma')>Dot / comma</option></select></div>
                    <div class="col-md-3"><label class="form-label">Decimal separator</label><select name="decimal_separator" class="form-select"><option value="." @selected(($regional['decimal_separator'] ?? '.') === '.')>.</option><option value="," @selected(($regional['decimal_separator'] ?? '.') === ',')>,</option></select></div>
                    <div class="col-md-3"><label class="form-label">Thousands separator</label><select name="thousands_separator" class="form-select"><option value="," @selected(($regional['thousands_separator'] ?? ',') === ',')>,</option><option value="." @selected(($regional['thousands_separator'] ?? ',') === '.')>.</option><option value=" " @selected(($regional['thousands_separator'] ?? ',') === ' ')>Space</option></select></div>
                    <div class="col-md-3"><label class="form-label">Default language</label><input name="default_language" class="form-control" maxlength="10" value="{{ old('default_language', $regional['default_language'] ?? 'en') }}" required></div>
                    <div class="col-12"><button class="btn btn-primary">Save regional settings</button></div>
                </form>
            </div>

            <div class="tab-pane fade" id="branch">
                <div class="alert alert-secondary">Active branch: <strong>{{ $branch?->branch_name ?? 'None selected' }}</strong>. Branch overrides apply only to this branch.</div>
                @if ($branch)
                    <dl class="row"><dt class="col-sm-3">Branch code</dt><dd class="col-sm-9">{{ $branch->branch_code }}</dd><dt class="col-sm-3">Branch contact</dt><dd class="col-sm-9">{{ $branch->telephone ?? $branch->email ?? 'Configure branch contact details in Branch management.' }}</dd></dl>
                @else
                    <p class="text-body-secondary">Switch to an assigned branch in the top navigation to configure branch-specific overrides.</p>
                @endif
            </div>

            <div class="tab-pane fade" id="pos">
                <form method="POST" action="{{ route('system-settings.pos.update') }}" class="row g-3">@csrf @method('PUT')
                    <div class="col-md-3"><label class="form-label">Receipt format</label><select name="receipt_format" class="form-select"><option>thermal-80</option><option>thermal-58</option><option>thermal-a4</option></select></div>
                    <div class="col-md-3"><label class="form-label">Cash rounding</label><select name="cash_rounding" class="form-select"><option>none</option><option>nearest</option><option>up</option><option>down</option></select></div>
                    <div class="col-md-3"><label class="form-label">Barcode input</label><select name="barcode_input" class="form-select"><option>manual</option><option>scanner</option><option>hybrid</option></select></div>
                    <div class="col-md-3"><label class="form-label">Selling mode</label><select name="default_selling_mode" class="form-select"><option>retail</option><option>wholesale</option></select></div>
                    <div class="col-12"><label class="form-label">Default payment methods</label><input name="payment_methods[]" class="form-control mb-2" value="{{ $pos['payment_methods'][0] ?? 'Cash' }}" required><input name="payment_methods[]" class="form-control" value="{{ $pos['payment_methods'][1] ?? 'Card' }}"></div>
                    <div class="col-12"><button class="btn btn-primary" @disabled(!$branch)>Save branch POS settings</button></div>
                </form>
            </div>

            <div class="tab-pane fade" id="quotation-approval">
                <form method="POST" action="{{ route('system-settings.quotation-approval.update') }}" class="row g-3">
                    @csrf @method('PUT')
                    <div class="col-md-3">
                        <label class="form-label">Quotation approval</label>
                        <select name="requires_approval" class="form-select">
                            <option value="1" @selected((bool)($quotationApproval['requires_approval'] ?? false))>Required</option>
                            <option value="0" @selected(!($quotationApproval['requires_approval'] ?? false))>Not required</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Approval threshold</label>
                        <input name="approval_threshold" type="number" min="0" step="0.01" value="{{ $quotationApproval['approval_threshold'] ?? '0' }}" class="form-control" required>
                        <div class="form-text">Approvals are required at or above this value.</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Duty separation</label>
                        <select name="separation_of_duties" class="form-select">
                            <option value="1" @selected((bool)($quotationApproval['separation_of_duties'] ?? true))>Prevent self approval</option>
                            <option value="0" @selected(!($quotationApproval['separation_of_duties'] ?? true))>Allow self approval</option>
                        </select>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label">Authorized approvers</label>
                        <select name="authorized_approver_ids[]" class="form-select" multiple size="6">
                            @foreach($approvers as $approver)
                                <option value="{{ $approver->id }}" @selected(in_array($approver->id, $quotationApproval['authorized_approver_ids'] ?? [], true))>{{ $approver->name }} · {{ $approver->email }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12"><button class="btn btn-primary">Save quotation approval settings</button></div>
                </form>
            </div>

            <div class="tab-pane fade" id="sales-order-approval">
                <form method="POST" action="{{ route('system-settings.sales-order-approval.update') }}" class="row g-3">
                    @csrf @method('PUT')
                    <div class="col-md-3"><label class="form-label">Approval required</label><select name="requires_approval" class="form-select"><option value="1" @selected((bool)($salesOrderApproval['requires_approval']??false))>Required</option><option value="0" @selected(!($salesOrderApproval['requires_approval']??false))>Not required</option></select></div>
                    <div class="col-md-3"><label class="form-label">Approval threshold</label><input name="approval_threshold" type="number" min="0" step="0.01" value="{{ $salesOrderApproval['approval_threshold']??'0' }}" class="form-control" required></div>
                    <div class="col-md-3"><label class="form-label">Duty separation</label><select name="separation_of_duties" class="form-select"><option value="1" @selected((bool)($salesOrderApproval['separation_of_duties']??true))>Prevent self approval</option><option value="0" @selected(!($salesOrderApproval['separation_of_duties']??true))>Allow self approval</option></select></div>
                    <div class="col-md-12"><label class="form-label">Authorized approvers</label><select name="authorized_approver_ids[]" class="form-select" multiple size="6">@foreach($approvers as $approver)<option value="{{ $approver->id }}" @selected(in_array($approver->id,$salesOrderApproval['authorized_approver_ids']??[],true))>{{ $approver->name }} · {{ $approver->email }}</option>@endforeach</select></div>
                    <div class="col-12"><button class="btn btn-primary">Save Sales Order approval settings</button></div>
                </form>
            </div>

            <div class="tab-pane fade" id="invoice-approval">
                <form method="POST" action="{{ route('system-settings.invoice-approval.update') }}" class="row g-3">
                    @csrf @method('PUT')
                    <div class="col-md-3"><label class="form-label">Approval required</label><select name="requires_approval" class="form-select"><option value="1" @selected((bool)($invoiceApproval['requires_approval']??false))>Required</option><option value="0" @selected(!($invoiceApproval['requires_approval']??false))>Not required</option></select></div>
                    <div class="col-md-3"><label class="form-label">Approval threshold</label><input name="approval_threshold" type="number" min="0" step="0.01" value="{{ $invoiceApproval['approval_threshold']??'0' }}" class="form-control" required></div>
                    <div class="col-md-3"><label class="form-label">Duty separation</label><select name="separation_of_duties" class="form-select"><option value="1" @selected((bool)($invoiceApproval['separation_of_duties']??true))>Prevent self approval</option><option value="0" @selected(!($invoiceApproval['separation_of_duties']??true))>Allow self approval</option></select></div>
                    <div class="col-md-12"><label class="form-label">Authorized approvers</label><select name="authorized_approver_ids[]" class="form-select" multiple size="6">@foreach($approvers as $approver)<option value="{{ $approver->id }}" @selected(in_array($approver->id,$invoiceApproval['authorized_approver_ids']??[],true))>{{ $approver->name }} · {{ $approver->email }}</option>@endforeach</select></div>
                    <div class="col-12"><button class="btn btn-primary">Save invoice approval settings</button></div>
                </form>
            </div>

            <div class="tab-pane fade" id="security">
                <form method="POST" action="{{ route('system-settings.security.update') }}" class="row g-3">@csrf @method('PUT')
                    <div class="col-md-3"><label class="form-label">Session timeout (minutes)</label><input name="session_timeout_minutes" type="number" min="5" max="1440" value="{{ $security['session_timeout_minutes'] ?? 120 }}" class="form-control" required></div>
                    <div class="col-md-3"><label class="form-label">Invitation expiry (hours)</label><input name="invitation_expiry_hours" type="number" min="1" max="720" value="{{ $security['invitation_expiry_hours'] ?? config('invitations.expiry_hours') }}" class="form-control" required></div>
                    <div class="col-md-3"><label class="form-label">Minimum password length</label><input name="password_minimum_length" type="number" min="12" max="64" value="{{ $security['password_minimum_length'] ?? config('auth.password_policy.minimum_length') }}" class="form-control" required></div>
                    <div class="col-md-3"><label class="form-label">Login maximum attempts</label><input name="login_max_attempts" type="number" min="3" max="20" value="{{ $security['login_max_attempts'] ?? 5 }}" class="form-control" required></div>
                    <div class="col-12"><div class="form-check form-switch"><input type="hidden" name="password_require_numbers" value="0"><input class="form-check-input" type="checkbox" name="password_require_numbers" value="1" @checked($security['password_require_numbers'] ?? true)> Require numbers</div><div class="form-check form-switch"><input type="hidden" name="password_require_mixed_case" value="0"><input class="form-check-input" type="checkbox" name="password_require_mixed_case" value="1" @checked($security['password_require_mixed_case'] ?? false)> Require mixed case</div><div class="form-check form-switch"><input type="hidden" name="password_require_symbols" value="0"><input class="form-check-input" type="checkbox" name="password_require_symbols" value="1" @checked($security['password_require_symbols'] ?? false)> Require symbols</div></div>
                    <div class="col-12"><button class="btn btn-primary">Save security settings</button></div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
