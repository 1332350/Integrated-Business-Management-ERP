<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerActivity;
use App\Models\CustomerAddress;
use App\Models\CustomerCategory;
use App\Models\CustomerContact;
use App\Models\CustomerCreditReview;
use App\Models\CustomerDocument;
use App\Models\CustomerFollowup;
use App\Models\CustomerGroup;
use App\Models\CustomerReview;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserAccessPolicy;
use App\Services\AuditService;
use App\Services\CrmService;
use App\Services\LocationAccessService;
use App\Services\TenantContextService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CrmController extends Controller
{
    public function __construct(private readonly CrmService $crm, private readonly TenantContextService $tenants, private readonly LocationAccessService $locations) {}

    public function dashboard(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $customers = Customer::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id);
        $customers = $this->applyBranchVisibility($request, $tenant, $company, $customers);
        $basePending = CustomerFollowup::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->whereIn('status', ['pending', 'in_progress']);
        $activeBranchId = (int) $request->session()->get('active_branch_id');
        if ($activeBranchId > 0) {
            $basePending->whereHas('customer', fn ($query) => $query->where('branch_id', $activeBranchId));
        } else {
            $basePending->whereHas('customer', fn ($query) => $this->applyBranchVisibility($request, $tenant, $company, $query));
        }
        $data = [
            'totalCustomers' => (clone $customers)->count(),
            'activeCustomers' => (clone $customers)->where('status', 'active')->count(),
            'inactiveCustomers' => (clone $customers)->where('status', 'inactive')->count(),
            'newCustomers' => (clone $customers)->where('created_at', '>=', now()->subDays(30))->count(),
            'pendingFollowups' => (clone $basePending)->count(),
            'overdueFollowups' => (clone $basePending)->where('scheduled_at', '<', now())->count(),
            'pendingCreditReviews' => CustomerCreditReview::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('approval_status', 'pending')->count(),
            'categoryDistribution' => (clone $customers)->selectRaw('category_id, count(*) as aggregate')->whereNotNull('category_id')->groupBy('category_id')->with('category')->get(),
            'recentCustomers' => (clone $customers)->latest()->limit(8)->get(),
            'upcomingFollowups' => (clone $basePending)->where('scheduled_at', '>=', now())->orderBy('scheduled_at')->limit(8)->get(),
            'overdueItems' => (clone $basePending)->where('scheduled_at', '<', now())->orderBy('scheduled_at')->limit(8)->get(),
        ];

        return view('crm.dashboard', $data);
    }

    public function index(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'archived'])],
            'category' => ['nullable', 'integer'],
        ]);
        $customers = Customer::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id);
        $customers = $this->applyBranchVisibility($request, $tenant, $company, $customers)
            ->with(['category', 'groups', 'creditProfile'])
            ->when($validated['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($search).'%'])->orWhereRaw('LOWER(customer_code) LIKE ?', ['%'.mb_strtolower($search).'%'])->orWhereRaw('LOWER(email) LIKE ?', ['%'.mb_strtolower($search).'%'])))
            ->when(isset($validated['status']), fn ($q) => $q->where('status', $validated['status']))
            ->when(isset($validated['category']), fn ($q) => $q->where('category_id', (int) $validated['category']))
            ->latest()->paginate(20)->withQueryString();
        $categories = CustomerCategory::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('is_active', true)->orderBy('name')->get();

        return view('crm.customers.index', compact('customers', 'categories'));
    }

    public function create(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $categories = CustomerCategory::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('is_active', true)->get();
        $groups = CustomerGroup::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('is_active', true)->get();
        $branches = Branch::query()->where('company_id', $company->id)->where('is_active', true)->get();
        $salespeople = User::query()->whereHas('tenantMemberships', fn ($q) => $q->where('tenant_id', $tenant->id)->where('status', 'active'))->get();

        return view('crm.customers.create', compact('categories', 'groups', 'branches', 'salespeople'));
    }

    public function store(Request $request): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $data = $this->validateCustomer($request, $company);
        $customer = $this->crm->createCustomer($tenant, $company, $request->user(), $data);

        return redirect()->route('crm.customers.show', $customer)->with('status', 'Customer created.');
    }

    public function show(Request $request, Customer $customer): View
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureCustomer($tenant, $company, $customer);
        $customer->load(['category', 'groups', 'contacts', 'addresses', 'followups.assignee', 'creditProfile', 'creditReviews', 'documents', 'activities.actor', 'reviews.recorder']);

        return view('crm.customers.show', compact('customer'));
    }

    public function edit(Request $request, Customer $customer): View
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureCustomer($tenant, $company, $customer);
        $categories = CustomerCategory::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('is_active', true)->get();
        $groups = CustomerGroup::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('is_active', true)->get();
        $branches = Branch::query()->where('company_id', $company->id)->where('is_active', true)->get();
        $salespeople = User::query()->whereHas('tenantMemberships', fn ($q) => $q->where('tenant_id', $tenant->id)->where('status', 'active'))->get();

        return view('crm.customers.edit', compact('customer', 'categories', 'groups', 'branches', 'salespeople'));
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureCustomer($tenant, $company, $customer);
        $data = $this->validateCustomer($request, $company, $customer);
        $this->crm->updateCustomer($tenant, $customer, $request->user(), $data);

        return redirect()->route('crm.customers.show', $customer)->with('status', 'Customer updated.');
    }

    public function archive(Request $request, Customer $customer): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureCustomer($tenant, $company, $customer);
        $this->crm->archiveCustomer($tenant, $customer, $request->user());

        return redirect()->route('crm.customers.index')->with('status', 'Customer archived.');
    }

    public function categories(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $categories = CustomerCategory::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->latest()->paginate(20);

        return view('crm.categories.index', compact('categories'));
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'code' => ['required', 'string', 'max:120'], 'is_active' => ['nullable', 'boolean']]);
        $data['code'] = strtoupper(trim($data['code']));
        $request->validate(['code' => [Rule::unique('customer_categories', 'code')->where(fn ($q) => $q->where('tenant_id', $tenant->id)->where('company_id', $company->id))]]);
        CustomerCategory::query()->create([...$data, 'tenant_id' => $tenant->id, 'company_id' => $company->id, 'is_active' => $request->boolean('is_active', true)]);

        return back()->with('status', 'Customer category saved.');
    }

    public function groups(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $groups = CustomerGroup::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->latest()->paginate(20);

        return view('crm.groups.index', compact('groups'));
    }

    public function storeGroup(Request $request): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'code' => ['required', 'string', 'max:120'], 'is_active' => ['nullable', 'boolean']]);
        $data['code'] = strtoupper(trim($data['code']));
        $request->validate(['code' => [Rule::unique('customer_groups', 'code')->where(fn ($q) => $q->where('tenant_id', $tenant->id)->where('company_id', $company->id))]]);
        CustomerGroup::query()->create([...$data, 'tenant_id' => $tenant->id, 'company_id' => $company->id, 'is_active' => $request->boolean('is_active', true)]);

        return back()->with('status', 'Customer group saved.');
    }

    public function updateCategory(Request $request, CustomerCategory $category): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        abort_unless((int) $category->tenant_id === (int) $tenant->id && (int) $category->company_id === (int) $company->id, 404);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'code' => ['required', 'string', 'max:120'], 'is_active' => ['sometimes', 'boolean']]);
        $data['code'] = strtoupper(trim($data['code']));
        $request->validate(['code' => [Rule::unique('customer_categories', 'code')->where(fn ($q) => $q->where('tenant_id', $tenant->id)->where('company_id', $company->id))->ignore($category->id)]]);
        $old = $category->only(['name', 'code', 'is_active']);
        $category->fill([...$data, 'is_active' => $request->boolean('is_active', true)])->save();
        app(AuditService::class)->record($tenant, $request->user(), 'crm.category.updated', 'crm', null, $old, $category->only(array_keys($old)));

        return back()->with('status', 'Customer category updated.');
    }

    public function deleteCategory(Request $request, CustomerCategory $category): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        abort_unless((int) $category->tenant_id === (int) $tenant->id && (int) $category->company_id === (int) $company->id, 404);
        abort_unless(! Customer::query()->where('category_id', $category->id)->exists(), 422, 'The category is in use.');
        $old = $category->only(['name', 'code', 'is_active']);
        $category->delete();
        app(AuditService::class)->record($tenant, $request->user(), 'crm.category.deleted', 'crm', null, $old, null);

        return back()->with('status', 'Customer category deleted.');
    }

    public function updateGroup(Request $request, CustomerGroup $group): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        abort_unless((int) $group->tenant_id === (int) $tenant->id && (int) $group->company_id === (int) $company->id, 404);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'code' => ['required', 'string', 'max:120'], 'is_active' => ['sometimes', 'boolean']]);
        $data['code'] = strtoupper(trim($data['code']));
        $request->validate(['code' => [Rule::unique('customer_groups', 'code')->where(fn ($q) => $q->where('tenant_id', $tenant->id)->where('company_id', $company->id))->ignore($group->id)]]);
        $old = $group->only(['name', 'code', 'is_active']);
        $group->fill([...$data, 'is_active' => $request->boolean('is_active', true)])->save();
        app(AuditService::class)->record($tenant, $request->user(), 'crm.group.updated', 'crm', null, $old, $group->only(array_keys($old)));

        return back()->with('status', 'Customer group updated.');
    }

    public function deleteGroup(Request $request, CustomerGroup $group): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        abort_unless((int) $group->tenant_id === (int) $tenant->id && (int) $group->company_id === (int) $company->id, 404);
        abort_unless(! $group->customers()->exists(), 422, 'The group is assigned to customers.');
        $old = $group->only(['name', 'code', 'is_active']);
        $group->delete();
        app(AuditService::class)->record($tenant, $request->user(), 'crm.group.deleted', 'crm', null, $old, null);

        return back()->with('status', 'Customer group deleted.');
    }

    public function storeContact(Request $request, Customer $customer): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureCustomer($tenant, $company, $customer);
        $data = $request->validate(['name' => ['required', 'string', 'max:160'], 'designation' => ['nullable', 'string', 'max:120'], 'department' => ['nullable', 'string', 'max:120'], 'email' => ['nullable', 'email'], 'telephone' => ['nullable', 'string', 'max:40'], 'mobile' => ['nullable', 'string', 'max:40'], 'is_primary' => ['nullable', 'boolean'], 'is_billing' => ['nullable', 'boolean'], 'is_decision_maker' => ['nullable', 'boolean'], 'is_active' => ['nullable', 'boolean']]);
        DB::transaction(function () use ($tenant, $company, $customer, $data, $request): void {
            if ($request->boolean('is_primary')) {
                CustomerContact::query()->where('customer_id', $customer->id)->update(['is_primary' => false]);
            }
            $contact = CustomerContact::query()->create([...$data, 'tenant_id' => $tenant->id, 'company_id' => $company->id, 'customer_id' => $customer->id, 'is_primary' => $request->boolean('is_primary'), 'is_billing' => $request->boolean('is_billing'), 'is_decision_maker' => $request->boolean('is_decision_maker'), 'is_active' => $request->boolean('is_active', true)]);
            app(AuditService::class)->record($tenant, $request->user(), 'crm.contact.created', 'crm', $customer, null, $contact->only(['name', 'designation', 'email', 'mobile', 'is_primary', 'is_active']));
        });

        return back()->with('status', 'Contact saved.');
    }

    public function storeAddress(Request $request, Customer $customer): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureCustomer($tenant, $company, $customer);
        $data = $request->validate(['address_type' => ['required', Rule::in(['registered', 'billing', 'delivery', 'other'])], 'address_line_1' => ['nullable', 'string', 'max:255'], 'address_line_2' => ['nullable', 'string', 'max:255'], 'city' => ['nullable', 'string', 'max:120'], 'district' => ['nullable', 'string', 'max:120'], 'province' => ['nullable', 'string', 'max:120'], 'postal_code' => ['nullable', 'string', 'max:24'], 'country' => ['nullable', 'string', 'max:120'], 'is_default' => ['nullable', 'boolean']]);
        DB::transaction(function () use ($tenant, $company, $customer, $data, $request): void {
            if ($request->boolean('is_default')) {
                CustomerAddress::query()->where('customer_id', $customer->id)->update(['is_default' => false]);
            }
            $address = CustomerAddress::query()->create([...$data, 'tenant_id' => $tenant->id, 'company_id' => $company->id, 'customer_id' => $customer->id, 'is_default' => $request->boolean('is_default')]);
            app(AuditService::class)->record($tenant, $request->user(), 'crm.address.created', 'crm', $customer, null, $address->only(['address_type', 'address_line_1', 'city', 'country', 'is_default']));
        });

        return back()->with('status', 'Address saved.');
    }

    public function updateAddress(Request $request, Customer $customer, CustomerAddress $address): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureCustomer($tenant, $company, $customer);
        abort_unless((int) $address->customer_id === (int) $customer->id && (int) $address->tenant_id === (int) $tenant->id, 404);
        $data = $request->validate(['address_type' => ['required', Rule::in(['registered', 'billing', 'delivery', 'other'])], 'address_line_1' => ['nullable', 'string', 'max:255'], 'address_line_2' => ['nullable', 'string', 'max:255'], 'city' => ['nullable', 'string', 'max:120'], 'district' => ['nullable', 'string', 'max:120'], 'province' => ['nullable', 'string', 'max:120'], 'postal_code' => ['nullable', 'string', 'max:24'], 'country' => ['nullable', 'string', 'max:120'], 'is_default' => ['sometimes', 'boolean']]);
        DB::transaction(function () use ($tenant, $request, $address, $data, $customer): void {
            $old = $address->only(['address_type', 'address_line_1', 'city', 'country', 'is_default']);
            if ($request->boolean('is_default')) {
                CustomerAddress::query()->where('customer_id', $customer->id)->update(['is_default' => false]);
            }
            $address->fill([...$data, 'is_default' => $request->boolean('is_default')])->save();
            app(AuditService::class)->record($tenant, $request->user(), 'crm.address.updated', 'crm', $customer, $old, $address->only(array_keys($old)));
        });

        return back()->with('status', 'Address updated.');
    }

    public function deleteAddress(Request $request, Customer $customer, CustomerAddress $address): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureCustomer($tenant, $company, $customer);
        abort_unless((int) $address->customer_id === (int) $customer->id && (int) $address->tenant_id === (int) $tenant->id, 404);
        $old = $address->only(['address_type', 'address_line_1', 'city', 'country', 'is_default']);
        $address->delete();
        app(AuditService::class)->record($tenant, $request->user(), 'crm.address.deleted', 'crm', $customer, $old, null);

        return back()->with('status', 'Address deleted.');
    }

    public function followups(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $followups = CustomerFollowup::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)
            ->whereHas('customer', fn ($query) => $this->applyBranchVisibility($request, $tenant, $company, $query))
            ->with(['customer', 'assignee', 'contact'])->orderByRaw("CASE WHEN scheduled_at < ? AND status IN ('pending','in_progress') THEN 0 ELSE 1 END", [now()])->orderByDesc('scheduled_at')->paginate(20);
        $customers = $this->applyBranchVisibility($request, $tenant, $company, Customer::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id))->where('status', 'active')->orderBy('name')->get();

        return view('crm.followups.index', compact('followups', 'customers'));
    }

    public function storeFollowup(Request $request): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $data = $request->validate(['customer_id' => ['required', 'integer'], 'contact_id' => ['nullable', 'integer'], 'assigned_to' => ['nullable', 'integer'], 'activity_type' => ['required', Rule::in(['call', 'email', 'whatsapp', 'meeting', 'sales_visit', 'site_visit', 'payment_reminder', 'task'])], 'subject' => ['required', 'string', 'max:160'], 'description' => ['nullable', 'string'], 'scheduled_at' => ['required', 'date'], 'priority' => ['required', Rule::in(['low', 'normal', 'high', 'urgent'])], 'status' => ['required', Rule::in(['pending', 'in_progress', 'completed', 'cancelled'])], 'outcome' => ['nullable', 'string'], 'completed_at' => ['nullable', 'date'], 'next_followup_at' => ['nullable', 'date']]);
        $customer = Customer::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->findOrFail($data['customer_id']);
        $this->ensureCustomer($tenant, $company, $customer);
        $this->crm->createFollowup($tenant, $customer, $request->user(), $data);

        return back()->with('status', 'Follow-up scheduled.');
    }

    public function completeFollowup(Request $request, CustomerFollowup $followup): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        abort_unless((int) $followup->tenant_id === (int) $tenant->id && (int) $followup->company_id === (int) $company->id, 404);
        $customer = Customer::query()->whereKey($followup->customer_id)->firstOrFail();
        $this->ensureCustomer($tenant, $company, $customer);
        $data = $request->validate(['outcome' => ['nullable', 'string'], 'next_followup_at' => ['nullable', 'date']]);
        $followup->forceFill(['status' => 'completed', 'outcome' => $data['outcome'] ?? null, 'completed_at' => now(), 'next_followup_at' => $data['next_followup_at'] ?? null])->save();
        app(AuditService::class)->record($tenant, $request->user(), 'crm.followup.completed', 'crm', $followup, null, ['status' => 'completed']);

        return back()->with('status', 'Follow-up completed.');
    }

    public function cancelFollowup(Request $request, CustomerFollowup $followup): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        abort_unless((int) $followup->tenant_id === (int) $tenant->id && (int) $followup->company_id === (int) $company->id, 404);
        $customer = Customer::query()->whereKey($followup->customer_id)->firstOrFail();
        $this->ensureCustomer($tenant, $company, $customer);
        $followup->forceFill(['status' => 'cancelled', 'completed_at' => now(), 'outcome' => $request->input('outcome')])->save();
        app(AuditService::class)->record($tenant, $request->user(), 'crm.followup.cancelled', 'crm', $followup, ['status' => 'pending'], ['status' => 'cancelled']);

        return back()->with('status', 'Follow-up cancelled.');
    }

    public function storeActivity(Request $request, Customer $customer): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureCustomer($tenant, $company, $customer);
        $data = $request->validate([
            'activity_type' => ['required', Rule::in(['call', 'meeting', 'email', 'visit', 'note', 'general'])],
            'summary' => ['required', 'string', 'max:255'],
            'activity_date' => ['required', 'date'],
            'assigned_to' => ['nullable', 'integer'],
        ]);
        if (isset($data['assigned_to'])) {
            abort_unless(User::query()->whereHas('tenantMemberships', fn ($q) => $q->where('tenant_id', $tenant->id)->where('status', 'active'))->whereKey($data['assigned_to'])->exists(), 422, 'The assignee is not active in this tenant.');
        }
        $activity = CustomerActivity::query()->create([...$data, 'tenant_id' => $tenant->id, 'company_id' => $company->id, 'customer_id' => $customer->id, 'actor_id' => $request->user()->id]);
        app(AuditService::class)->record($tenant, $request->user(), 'crm.activity.created', 'crm', $customer, null, ['activity_type' => $activity->activity_type, 'summary' => $activity->summary, 'activity_date' => $activity->activity_date]);

        return back()->with('status', 'Customer activity recorded.');
    }

    public function updateActivity(Request $request, Customer $customer, CustomerActivity $activity): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureCustomer($tenant, $company, $customer);
        abort_unless((int) $activity->tenant_id === (int) $tenant->id && (int) $activity->customer_id === (int) $customer->id, 404);
        $data = $request->validate(['activity_type' => ['required', Rule::in(['call', 'meeting', 'email', 'visit', 'note', 'general'])], 'summary' => ['required', 'string', 'max:255'], 'activity_date' => ['required', 'date'], 'assigned_to' => ['nullable', 'integer']]);
        $old = $activity->only(['activity_type', 'summary', 'activity_date', 'assigned_to']);
        $activity->fill($data)->save();
        app(AuditService::class)->record($tenant, $request->user(), 'crm.activity.updated', 'crm', $customer, $old, $activity->only(array_keys($old)));

        return back()->with('status', 'Customer activity updated.');
    }

    public function deleteActivity(Request $request, Customer $customer, CustomerActivity $activity): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureCustomer($tenant, $company, $customer);
        abort_unless((int) $activity->tenant_id === (int) $tenant->id && (int) $activity->customer_id === (int) $customer->id, 404);
        $old = $activity->only(['activity_type', 'summary', 'activity_date', 'assigned_to']);
        $activity->delete();
        app(AuditService::class)->record($tenant, $request->user(), 'crm.activity.deleted', 'crm', $customer, $old, null);

        return back()->with('status', 'Customer activity deleted.');
    }

    public function storeReview(Request $request, Customer $customer): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureCustomer($tenant, $company, $customer);
        $data = $request->validate(['review_date' => ['required', 'date'], 'rating' => ['required', 'integer', 'between:1,5'], 'feedback' => ['nullable', 'string', 'max:5000'], 'status' => ['required', Rule::in(['submitted', 'approved', 'rejected', 'internal'])], 'internal_notes' => ['nullable', 'string', 'max:5000']]);
        $review = CustomerReview::query()->create([...$data, 'tenant_id' => $tenant->id, 'company_id' => $company->id, 'customer_id' => $customer->id, 'recorded_by' => $request->user()->id]);
        app(AuditService::class)->record($tenant, $request->user(), 'crm.review.created', 'crm', $customer, null, ['review_date' => $review->review_date, 'rating' => $review->rating, 'status' => $review->status]);

        return back()->with('status', 'Customer review recorded.');
    }

    public function credit(Request $request, Customer $customer): View
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureCustomer($tenant, $company, $customer);
        $customer->load(['creditProfile', 'creditReviews.requestedBy', 'creditReviews.approvedBy']);

        return view('crm.credit.show', compact('customer'));
    }

    public function requestCredit(Request $request, Customer $customer): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureCustomer($tenant, $company, $customer);
        $data = $request->validate(['new_limit' => ['required', 'numeric', 'min:0', 'decimal:0,2'], 'reason' => ['required', 'string', 'max:1000']]);
        $this->crm->requestCreditReview($tenant, $customer, $request->user(), $data);

        return back()->with('status', 'Credit limit change requested.');
    }

    public function approveCredit(Request $request, CustomerCreditReview $review): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        abort_unless((int) $review->tenant_id === (int) $tenant->id && (int) $review->company_id === (int) $company->id, 404);
        $customer = Customer::query()->whereKey($review->customer_id)->firstOrFail();
        $this->ensureCustomer($tenant, $company, $customer);
        abort_unless($review->approval_status === 'pending', 422, 'This credit review is no longer pending.');
        DB::transaction(function () use ($tenant, $review, $request): void {
            $review = $this->crm->approveCreditReview($tenant, $review, $request->user());
            app(AuditService::class)->record($tenant, $request->user(), 'crm.credit.approved', 'crm', $review, null, ['approval_status' => 'approved', 'new_limit' => $review->new_limit]);
        });

        return back()->with('status', 'Credit review approved.');
    }

    public function rejectCredit(Request $request, CustomerCreditReview $review): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        abort_unless((int) $review->tenant_id === (int) $tenant->id && (int) $review->company_id === (int) $company->id, 404);
        $customer = Customer::query()->whereKey($review->customer_id)->firstOrFail();
        $this->ensureCustomer($tenant, $company, $customer);
        abort_unless($review->approval_status === 'pending', 422, 'This credit review is no longer pending.');
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        DB::transaction(function () use ($tenant, $review, $request, $data): void {
            $review->forceFill(['approval_status' => 'rejected', 'approved_by' => $request->user()->id, 'approved_at' => now()])->save();
            app(AuditService::class)->record($tenant, $request->user(), 'crm.credit.rejected', 'crm', $review, null, ['approval_status' => 'rejected', 'reason' => $data['reason'] ?? null]);
        });

        return back()->with('status', 'Credit review rejected.');
    }

    public function statements(Request $request, Customer $customer): View
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureCustomer($tenant, $company, $customer);
        $customer->load(['creditProfile', 'creditReviews']);

        return view('crm.statements.show', compact('customer'));
    }

    public function statementIndex(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $customers = Customer::query()
            ->where('tenant_id', $tenant->id)
            ->where('company_id', $company->id);
        $customers = $this->applyBranchVisibility($request, $tenant, $company, $customers)
            ->with('creditProfile')
            ->where('status', 'active')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('crm.statements.index', compact('customers'));
    }

    public function creditIndex(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $customers = Customer::query()
            ->where('tenant_id', $tenant->id)
            ->where('company_id', $company->id);
        $customers = $this->applyBranchVisibility($request, $tenant, $company, $customers)
            ->with(['creditProfile', 'creditReviews' => fn ($query) => $query->latest()->limit(5)])
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('crm.credit.index', compact('customers'));
    }

    public function reports(Request $request): View
    {
        [$tenant,$company] = $this->scope($request);
        $validated = $request->validate([
            'report' => ['nullable', Rule::in(['master', 'category', 'activity', 'followup', 'credit', 'registration'])],
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'archived'])],
            'category' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $customers = Customer::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id);
        $customers = $this->applyBranchVisibility($request, $tenant, $company, $customers)
            ->with(['category', 'creditProfile', 'salesperson', 'activities', 'followups'])
            ->when(isset($validated['search']), fn ($q) => $q->where(fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($validated['search']).'%'])->orWhereRaw('LOWER(customer_code) LIKE ?', ['%'.mb_strtolower($validated['search']).'%'])))
            ->when(isset($validated['status']), fn ($q) => $q->where('status', $validated['status']))
            ->when(isset($validated['category']), fn ($q) => $q->where('category_id', (int) $validated['category']))
            ->when(isset($validated['from']), fn ($q) => $q->whereDate('created_at', '>=', $validated['from']))
            ->when(isset($validated['to']), fn ($q) => $q->whereDate('created_at', '<=', $validated['to']))
            ->latest()->paginate(30)->withQueryString();

        return view('crm.reports.index', array_merge(compact('customers'), ['report' => $validated['report'] ?? 'master', 'categories' => CustomerCategory::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->where('is_active', true)->get()]));
    }

    public function uploadDocument(Request $request, Customer $customer): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureCustomer($tenant, $company, $customer);
        $data = $request->validate(['title' => ['required', 'string', 'max:160'], 'document_type' => ['required', 'string', 'max:32'], 'document' => ['required', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg,doc,docx,xls,xlsx,csv']]);
        $file = $request->file('document');
        $path = $file->store("crm/{$tenant->id}/{$company->id}/{$customer->id}", 'local');
        CustomerDocument::query()->create(['tenant_id' => $tenant->id, 'company_id' => $company->id, 'customer_id' => $customer->id, 'title' => $data['title'], 'document_type' => $data['document_type'], 'disk' => 'local', 'path' => $path, 'mime_type' => $file->getMimeType(), 'size' => $file->getSize(), 'uploaded_by' => $request->user()->id]);
        app(AuditService::class)->record($tenant, $request->user(), 'crm.document.uploaded', 'crm', $customer, null, ['title' => $data['title'], 'document_type' => $data['document_type']]);

        return back()->with('status', 'Document uploaded.');
    }

    public function downloadDocument(Request $request, Customer $customer, CustomerDocument $document)
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureCustomer($tenant, $company, $customer);
        abort_unless((int) $document->tenant_id === (int) $tenant->id && (int) $document->company_id === (int) $company->id && (int) $document->customer_id === (int) $customer->id, 404);
        abort_unless(Storage::disk($document->disk)->exists($document->path), 404, 'The stored document is no longer available.');
        app(AuditService::class)->record($tenant, $request->user(), 'crm.document.downloaded', 'crm', $customer, null, ['document_id' => $document->id, 'title' => $document->title]);

        return Storage::disk($document->disk)->download($document->path, $document->title.'-'.basename($document->path));
    }

    public function deleteDocument(Request $request, Customer $customer, CustomerDocument $document): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureCustomer($tenant, $company, $customer);
        abort_unless((int) $document->tenant_id === (int) $tenant->id && (int) $document->company_id === (int) $company->id && (int) $document->customer_id === (int) $customer->id, 404);
        $old = $document->only(['title', 'document_type', 'path', 'mime_type', 'size']);
        Storage::disk($document->disk)->delete($document->path);
        $document->delete();
        app(AuditService::class)->record($tenant, $request->user(), 'crm.document.deleted', 'crm', $customer, $old, null);

        return back()->with('status', 'Document deleted.');
    }

    public function updateContact(Request $request, Customer $customer, CustomerContact $contact): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureCustomer($tenant, $company, $customer);
        abort_unless((int) $contact->customer_id === (int) $customer->id && (int) $contact->tenant_id === (int) $tenant->id, 404);
        $data = $request->validate(['name' => ['required', 'string', 'max:160'], 'designation' => ['nullable', 'string', 'max:120'], 'department' => ['nullable', 'string', 'max:120'], 'email' => ['nullable', 'email'], 'telephone' => ['nullable', 'string', 'max:40'], 'mobile' => ['nullable', 'string', 'max:40'], 'is_primary' => ['sometimes', 'boolean'], 'is_billing' => ['sometimes', 'boolean'], 'is_decision_maker' => ['sometimes', 'boolean'], 'is_active' => ['sometimes', 'boolean']]);
        DB::transaction(function () use ($contact, $data, $request, $tenant, $customer): void {
            $old = $contact->only(['name', 'designation', 'email', 'mobile', 'is_primary', 'is_active']);
            if ($request->boolean('is_primary')) {
                CustomerContact::query()->where('customer_id', $customer->id)->update(['is_primary' => false]);
            }
            $contact->fill([...$data, 'is_primary' => $request->boolean('is_primary'), 'is_billing' => $request->boolean('is_billing'), 'is_decision_maker' => $request->boolean('is_decision_maker'), 'is_active' => $request->boolean('is_active', true)])->save();
            app(AuditService::class)->record($tenant, $request->user(), 'crm.contact.updated', 'crm', $customer, $old, $contact->only(array_keys($old)));
        });

        return back()->with('status', 'Contact updated.');
    }

    public function deleteContact(Request $request, Customer $customer, CustomerContact $contact): RedirectResponse
    {
        [$tenant,$company] = $this->scope($request);
        $this->ensureCustomer($tenant, $company, $customer);
        abort_unless((int) $contact->customer_id === (int) $customer->id && (int) $contact->tenant_id === (int) $tenant->id, 404);
        $old = $contact->only(['name', 'designation', 'email', 'mobile', 'is_primary', 'is_active']);
        $contact->delete();
        app(AuditService::class)->record($tenant, $request->user(), 'crm.contact.deleted', 'crm', $customer, $old, null);

        return back()->with('status', 'Contact deleted.');
    }

    private function validateCustomer(Request $request, $company, ?Customer $customer = null): array
    {
        if (is_string($request->input('customer_code')) && trim($request->input('customer_code')) !== '') {
            $request->merge(['customer_code' => strtoupper(trim($request->input('customer_code')))]);
        }
        $data = $request->validate([
            'customer_code' => ['nullable', 'string', 'max:24', 'regex:/^[A-Z0-9_-]+$/'],
            'customer_type' => ['required', Rule::in(['individual', 'sole_proprietorship', 'partnership', 'private_limited', 'public_limited', 'government', 'other'])],
            'name' => ['required', 'string', 'max:160'], 'legal_name' => ['nullable', 'string', 'max:160'], 'display_name' => ['nullable', 'string', 'max:160'],
            'registration_number' => ['nullable', 'string', 'max:100'], 'identification_number' => ['nullable', 'string', 'max:100'], 'tax_registration_number' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer'], 'email' => ['nullable', 'email', 'max:255'], 'telephone' => ['nullable', 'string', 'max:40'], 'mobile' => ['nullable', 'string', 'max:40'], 'website' => ['nullable', 'url', 'max:255'],
            'payment_terms' => ['nullable', 'string', 'max:120'], 'currency_code' => ['nullable', 'string', 'size:3'], 'credit_limit' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'credit_eligible' => ['sometimes', 'boolean'], 'credit_period_days' => ['sometimes', 'integer', 'min:0', 'max:3650'],
            'branch_id' => ['nullable', 'integer'], 'assigned_salesperson_id' => ['nullable', 'integer'], 'status' => ['required', Rule::in(['active', 'inactive', 'archived'])], 'remarks' => ['nullable', 'string', 'max:5000'], 'group_ids' => ['nullable', 'array'], 'group_ids.*' => ['integer'],
        ]);
        $tenant = $this->tenants->current($request->user());
        $activeBranchId = (int) $request->session()->get('active_branch_id');
        if ($activeBranchId > 0) {
            if (isset($data['branch_id']) && (int) $data['branch_id'] !== $activeBranchId) {
                throw ValidationException::withMessages(['branch_id' => 'The customer branch must match the active branch context.']);
            }
            $data['branch_id'] = $activeBranchId;
        }
        if (isset($data['category_id']) && ! CustomerCategory::query()->where('tenant_id', $tenant->id)->where('company_id', $company->id)->whereKey($data['category_id'])->exists()) {
            throw ValidationException::withMessages(['category_id' => 'The selected category is invalid.']);
        }
        if (isset($data['branch_id'])) {
            $selectedBranch = Branch::query()->where('company_id', $company->id)->whereKey($data['branch_id'])->first();
            if (! $selectedBranch) {
                throw ValidationException::withMessages(['branch_id' => 'The selected branch is invalid.']);
            }
            if (! $this->locations->isOwner($tenant, $request->user()) && ! $this->locations->canAccessBranch($request->user(), $tenant, $selectedBranch, true)) {
                throw ValidationException::withMessages(['branch_id' => 'The selected branch is not authorized for this user.']);
            }
        }

        return $data;
    }

    private function scope(Request $request): array
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant, 403);
        $company = $tenant->companies()->orderBy('company_code')->first();
        abort_unless($company !== null, 404, 'Create a company profile before using CRM.');
        $activeBranchId = (int) $request->session()->get('active_branch_id');
        if ($activeBranchId) {
            $branch = Branch::query()->whereKey($activeBranchId)->where('company_id', $company->id)->first();
            if ($branch && ! $this->locations->canAccessBranch($request->user(), $tenant, $branch, false)) {
                abort(403);
            }
        }

        return [$tenant, $company];
    }

    private function ensureCustomer(Tenant $tenant, $company, Customer $customer): void
    {
        abort_unless((int) $customer->tenant_id === (int) $tenant->id && (int) $customer->company_id === (int) $company->id, 404);
        $activeBranchId = (int) request()->session()->get('active_branch_id');
        $user = request()->user();
        if ($activeBranchId > 0) {
            abort_unless($customer->branch_id !== null && (int) $customer->branch_id === $activeBranchId, 404);
            abort_unless($this->locations->canAccessBranch($user, $tenant, Branch::query()->findOrFail($activeBranchId)), 403);

            return;
        }
        if ($this->locations->isOwner($tenant, $user)) {
            return;
        }
        $policy = UserAccessPolicy::query()->where('tenant_id', $tenant->id)->where('user_id', $user->id)->first();
        if ($policy?->all_branches) {
            return;
        }
        abort_unless($customer->branch_id !== null, 404);
        abort_unless($this->locations->canAccessBranch($user, $tenant, Branch::query()->findOrFail($customer->branch_id)), 404);
    }

    private function applyBranchVisibility(Request $request, Tenant $tenant, $company, $query)
    {
        $activeBranchId = (int) $request->session()->get('active_branch_id');
        if ($activeBranchId > 0) {
            return $query->where('branch_id', $activeBranchId);
        }
        $user = $request->user();
        if ($this->locations->isOwner($tenant, $user)) {
            return $query;
        }
        $policy = UserAccessPolicy::query()->where('tenant_id', $tenant->id)->where('user_id', $user->id)->first();
        if ($policy?->all_branches) {
            return $query;
        }
        $assignedIds = DB::table('user_branch_access')
            ->where('tenant_id', $tenant->id)->where('user_id', $user->id)->pluck('branch_id');

        return $query->whereIn('branch_id',$assignedIds);
    }
}
