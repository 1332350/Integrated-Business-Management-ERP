<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'module' => ['nullable', 'string', 'max:120'],
            'action' => ['nullable', 'string', 'max:120'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant, 403);

        $search = $request->string('search')->trim()->toString();
        $module = $request->string('module')->trim()->toString();
        $action = $request->string('action')->trim()->toString();
        $dateFrom = $request->date('date_from');
        $dateTo = $request->date('date_to');
        $logs = AuditLog::query()
            ->where('tenant_id', $tenant->id)
            ->with(['actor:id,name,email', 'targetUser:id,name,email'])
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('action', 'like', '%'.$search.'%')
                    ->orWhere('reason', 'like', '%'.$search.'%')
                    ->orWhere('ip_address', 'like', '%'.$search.'%')
                    ->orWhereHas('actor', fn ($actor) => $actor->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%'))
                    ->orWhereHas('targetUser', fn ($target) => $target->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%'));
            }))
            ->when($module !== '', fn ($query) => $query->where('module', $module))
            ->when($action !== '', fn ($query) => $query->where('action', $action))
            ->when($dateFrom, fn ($query) => $query->whereDate('occurred_at', '>=', $dateFrom))
            ->when($dateTo, fn ($query) => $query->whereDate('occurred_at', '<=', $dateTo))
            ->latest('occurred_at')
            ->paginate(25)
            ->withQueryString();

        return view('audit-logs.index', [
            'logs' => $logs,
            'modules' => AuditLog::query()->where('tenant_id', $tenant->id)->distinct()->orderBy('module')->pluck('module'),
            'actions' => AuditLog::query()->where('tenant_id', $tenant->id)
                ->when($module !== '', fn ($query) => $query->where('module', $module))
                ->distinct()->orderBy('action')->pluck('action'),
        ]);
    }
}
