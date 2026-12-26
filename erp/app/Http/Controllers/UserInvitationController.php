<?php

namespace App\Http\Controllers;

use App\Http\Requests\AcceptUserInvitationRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\TenantContextService;
use App\Services\UserInvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class UserInvitationController extends Controller
{
    public function __construct(
        private readonly UserInvitationService $invitations,
    ) {}

    public function index(Request $request): View
    {
        $tenant = $this->tenant($request);
        $invitations = UserInvitation::query()
            ->where('tenant_id', $tenant->id)
            ->with(['user.profile', 'invitedBy', 'roles'])
            ->latest()
            ->paginate(15);

        return view('users.invitations.index', compact('invitations'));
    }

    public function resend(Request $request, int $invitation): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $record = UserInvitation::query()->where('tenant_id', $tenant->id)->findOrFail($invitation);
        abort_if($record->accepted_at || $record->revoked_at, 409, 'Only a pending invitation can be resent.');
        $target = $record->user;
        abort_unless($target instanceof User, 409, 'The invited account is no longer available.');
        $profile = $target->profile;
        $tenantProfile = $target->tenantProfiles()->where('tenant_id', $tenant->id)->first();
        $roleIds = $record->roles()->pluck('roles.id')->map(fn ($id) => (int) $id)->all();

        $newInvitation = $this->invitations->invite($tenant, $this->user($request), [
            'email' => $record->email,
            'first_name' => $profile?->first_name ?: $target->name,
            'last_name' => $profile?->last_name ?: '',
            'display_name' => $profile?->display_name,
            'mobile_number' => $profile?->mobile_number,
            'employee_code' => $tenantProfile?->employee_code,
            'department' => $tenantProfile?->department,
            'designation' => $tenantProfile?->designation,
            'role_ids' => $roleIds,
            'account_expires_at' => $target->tenantMemberships()->where('tenant_id', $tenant->id)->value('account_expires_at'),
        ]);

        return back()
            ->with('status', "One-time invitation link generated for {$newInvitation->email}. Copy it before leaving this page.")
            ->with('invitation_url', $newInvitation->invitationUrlForCreation)
            ->with('invitation_expires_at', $newInvitation->expires_at->toIso8601String());
    }

    public function revoke(Request $request, int $invitation): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $record = UserInvitation::query()->where('tenant_id', $tenant->id)->findOrFail($invitation);
        $this->invitations->revoke($tenant, $this->user($request), $record);

        return back()->with('status', 'Invitation revoked.');
    }

    public function acceptForm(string $token): Response
    {
        $invitation = $this->findPendingInvitation($token);

        return response()
            ->view('users.invitations.accept', ['invitation' => $invitation, 'token' => $token])
            ->withHeaders(['Referrer-Policy' => 'no-referrer']);
    }

    public function accept(
        AcceptUserInvitationRequest $request,
        string $token,
        TenantContextService $tenants,
    ): RedirectResponse
    {
        $invitation = $this->findPendingInvitation($token);
        $user = $this->invitations->accept($token, $request->validated('password'));
        Auth::login($user);
        $request->session()->regenerate();
        $tenants->select($user, (int) $invitation->tenant_id);

        return redirect()->route('tenant.dashboard')->with('status', 'Your account is ready.');
    }

    private function findPendingInvitation(string $token): UserInvitation
    {
        $invitation = UserInvitation::query()->where('token_hash', hash('sha256', $token))
            ->whereNull('accepted_at')->whereNull('revoked_at')
            ->where('expires_at', '>', now())->first();

        abort_unless(
            $invitation
                && hash_equals($invitation->token_hash, hash('sha256', $token)),
            404,
            'This invitation is invalid or has expired.',
        );

        return $invitation->load('tenant');
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant, 403);

        return $tenant;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
