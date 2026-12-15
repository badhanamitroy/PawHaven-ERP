<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\User;
use App\Services\InAppNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $query = User::query()->where(function ($query): void {
            $query->whereNull('role')->orWhere('role', '!=', 'staff');
        });

        if ($request->filled('role')) {
            $query->where('role', $request->input('role'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $users = $query->latest()->paginate(20)->withQueryString();

        $adminCount = User::where('role', 'admin')->count();
        $staffCount = User::where('role', 'staff')->count();
        $sellerCount = User::where('role', 'seller')->count();
        $customerCount = User::customers()->count();

        return view('admin.users.index', compact(
            'users',
            'adminCount',
            'staffCount',
            'sellerCount',
            'customerCount'
        ));
    }

    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'role' => ['required', Rule::in(['admin', 'staff', 'seller', 'customer'])],
        ]);

        $newRole = $validated['role'];
        $error = DB::transaction(function () use ($user, $newRole): ?string {
            // Lock administrator rows in a consistent order so concurrent role changes
            // cannot both pass the last-administrator check.
            $administrators = User::query()->where('role', 'admin')
                ->orderBy('id')->lockForUpdate()->get();
            $target = $administrators->firstWhere('id', $user->getKey())
                ?? User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $oldRole = $target->role ?? 'customer';

            if ($target->isStaff() || $newRole === 'staff') {
                return 'Employee account roles and access are managed by the Shop Owner through business assignments.';
            }

            if ($target->isSeller() && $newRole !== 'seller'
                && ($target->petListings()->exists() || $target->sellerOrders()->exists())) {
                return 'This Marketplace Seller account has owned marketplace records and cannot change identity role.';
            }

            if ($target->getKey() === auth()->id() && $newRole !== 'admin') {
                return 'For safety, you cannot remove your own administrator privileges.';
            }

            if ($oldRole === 'admin' && $newRole !== 'admin' && $administrators->count() <= 1) {
                return 'Cannot demote the last remaining administrator in the system.';
            }

            if ($oldRole === 'admin' && $newRole !== 'admin'
                && $target->businessMemberships()->where('is_active', true)->where('role', 'owner')->exists()) {
                return 'The primary Shop Owner cannot leave the administrator role without an approved ownership transfer.';
            }

            $target->forceFill(['role' => $newRole])->save();
            AdminAuditLog::record(
                'user.role_change',
                "Changed role for user #{$target->getKey()} from '{$oldRole}' to '{$newRole}'.",
                [
                    'target_user_id' => $target->getKey(),
                    'old_role' => $oldRole,
                    'new_role' => $newRole,
                ]
            );

            return null;
        }, 3);

        if ($error !== null) {
            return redirect()->route('admin.users.index')->with('error', $error);
        }

        return redirect()->route('admin.users.index')
            ->with('success', "Updated role for '{$user->name}' to '{$newRole}'.");
    }

    public function suspend(Request $request, User $user): RedirectResponse
    {
        if (! Schema::hasColumn('users', 'suspended_at')) {
            return redirect()->route('admin.users.index')
                ->with('error', 'Seller suspension columns are not migrated on the active database.');
        }

        if (! $user->isSeller()) {
            return redirect()->route('admin.users.index')
                ->with('error', 'Only Marketplace Seller accounts can be suspended from this control.');
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $user->forceFill([
            'suspended_at' => now(),
            'suspension_reason' => trim($validated['reason']),
            'suspended_by' => $request->user()?->getKey(),
        ])->save();

        AdminAuditLog::record(
            'user.seller.suspended',
            "Suspended Marketplace Seller #{$user->getKey()} ({$user->email}). Reason: {$validated['reason']}",
            [
                'target_user_id' => $user->getKey(),
                'reason' => $validated['reason'],
            ]
        );

        app(InAppNotificationService::class)->send(
            recipient: $user,
            category: 'marketplace',
            type: 'account.suspended',
            title: 'Seller account suspended',
            body: 'Your Marketplace Seller privileges were suspended. Reason: '.trim($validated['reason']),
            actionUrl: route('seller.dashboard', [], false),
            severity: 'urgent',
            meta: ['user_id' => $user->id],
            dedupeKey: 'seller:suspended:'.$user->id.':'.now()->timestamp,
        );

        return redirect()->route('admin.users.index')
            ->with('success', "Marketplace Seller '{$user->name}' has been suspended.");
    }

    public function reactivate(User $user): RedirectResponse
    {
        if (! Schema::hasColumn('users', 'suspended_at')) {
            return redirect()->route('admin.users.index')
                ->with('error', 'Seller suspension columns are not migrated on the active database.');
        }

        if (! $user->isSeller()) {
            return redirect()->route('admin.users.index')
                ->with('error', 'Only Marketplace Seller accounts can be reactivated from this control.');
        }

        $user->forceFill([
            'suspended_at' => null,
            'suspension_reason' => null,
            'suspended_by' => null,
        ])->save();

        AdminAuditLog::record(
            'user.seller.reactivated',
            "Reactivated Marketplace Seller #{$user->getKey()} ({$user->email}).",
            [
                'target_user_id' => $user->getKey(),
            ]
        );

        app(InAppNotificationService::class)->send(
            recipient: $user,
            category: 'marketplace',
            type: 'account.reactivated',
            title: 'Seller account reactivated',
            body: 'Your Marketplace Seller account has been reactivated.',
            actionUrl: route('seller.dashboard', [], false),
            severity: 'info',
            meta: ['user_id' => $user->id],
            dedupeKey: 'seller:reactivated:'.$user->id.':'.now()->timestamp,
        );

        return redirect()->route('admin.users.index')
            ->with('success', "Marketplace Seller '{$user->name}' has been reactivated.");
    }
}
