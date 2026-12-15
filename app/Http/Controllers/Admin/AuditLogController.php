<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\User;
use App\Services\BusinessAccessService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $access = app(BusinessAccessService::class);

        if ($user->isAdmin()) {
            $ownerCompanyId = $access->activeMemberships($user)
                ->first(fn ($membership): bool => $membership->role === BusinessAccessService::OWNER
                    && $membership->branch_id === null)
                ?->company_id;

            $query = AdminAuditLog::query()->withoutGlobalScope('business_access')
                ->where(function ($logQuery) use ($ownerCompanyId): void {
                    $logQuery->whereNull('company_id')->whereNull('branch_id');

                    if ($ownerCompanyId !== null) {
                        $logQuery->orWhere('company_id', (int) $ownerCompanyId);
                    }
                })
                ->with('user');
        } else {
            $canViewBusinessAudit = $access->activeMemberships($user)->contains(
                fn ($membership): bool => in_array($membership->role, [BusinessAccessService::OWNER, BusinessAccessService::MANAGER], true)
            );
            abort_unless($canViewBusinessAudit, 403);
            $query = AdminAuditLog::with('user');
        }

        if ($request->filled('action')) {
            $query->where('action', 'like', '%'.$request->input('action').'%');
        }

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%");
            });
        }

        $logs = $query->latest()->paginate(25)->withQueryString();

        return view('admin.audit-logs.index', compact('logs'));
    }
}
