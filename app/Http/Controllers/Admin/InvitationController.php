<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreInvitationRequest;
use App\Models\Branch;
use App\Models\Invitation;
use App\Models\User;
use App\Services\BusinessAccessService;
use App\Services\InvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class InvitationController extends Controller
{
    public function __construct(
        protected InvitationService $invitationService
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $this->authorizeInvitationList($user);

        $access = app(BusinessAccessService::class);
        $isShopOwner = $access->isShopOwner($user);

        if ($user->isAdmin() && $isShopOwner) {
            $company = $access->installationCompany();
            $scope = Invitation::query()->where(function ($query) use ($company): void {
                $query->where('role', 'seller')
                    ->orWhere(function ($managerQuery) use ($company): void {
                        $managerQuery->where('company_id', $company->id)
                            ->whereIn('role', ['manager', 'branch_manager']);
                    });
            });
        } elseif ($user->isAdmin()) {
            $scope = Invitation::query()->where('role', 'seller');
        } else {
            $company = $access->installationCompany();
            $scope = Invitation::query()->where('company_id', $company->id)
                ->whereIn('role', ['manager', 'branch_manager']);
        }

        $query = (clone $scope)->with(['branch', 'company', 'invitedBy', 'acceptedUser'])->latest();

        if ($request->filled('role')) {
            $role = $request->input('role');
            if ($role === 'manager' || $role === 'branch_manager') {
                $query->whereIn('role', ['manager', 'branch_manager']);
            } elseif ($role === 'seller') {
                $query->where('role', 'seller');
            }
        }

        if ($request->filled('status')) {
            $status = $request->input('status');
            match ($status) {
                'pending' => $query->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now()),
                'accepted' => $query->whereNotNull('accepted_at'),
                'revoked' => $query->whereNotNull('revoked_at'),
                'expired' => $query->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '<=', now()),
                default => null,
            };
        }

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('email', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        $invitations = $query->paginate(15)->withQueryString();

        $totalCount = (clone $scope)->count();
        $pendingCount = (clone $scope)->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->count();
        $acceptedCount = (clone $scope)->whereNotNull('accepted_at')->count();
        $sellerCount = (clone $scope)->where('role', 'seller')->count();
        $managerCount = (clone $scope)->whereIn('role', ['manager', 'branch_manager'])->count();

        return view('admin.invitations.index', compact(
            'invitations',
            'totalCount',
            'pendingCount',
            'acceptedCount',
            'sellerCount',
            'managerCount'
        ));
    }

    public function create(): View
    {
        $user = request()->user();
        $this->authorizeInvitationList($user);
        $canInviteEmployees = $user instanceof User && app(BusinessAccessService::class)
            ->activeMemberships($user)->contains(fn ($membership): bool => $membership->role === BusinessAccessService::OWNER);
        $branches = $canInviteEmployees
            ? Branch::query()->where('is_active', true)->orderBy('name')->get()
            : collect();

        return view('admin.invitations.create', [
            'branches' => $branches,
            'canInviteEmployees' => $canInviteEmployees,
            'canInviteMarketplaceSellers' => $user instanceof User && $user->isAdmin(),
        ]);
    }

    public function store(StoreInvitationRequest $request): RedirectResponse
    {
        try {
            $validated = $request->validated();
            $result = $this->invitationService->createInvitation(
                [
                    'email' => (string) $validated['email'],
                    'name' => isset($validated['name']) ? (string) $validated['name'] : null,
                    'role' => (string) $validated['role'],
                    'branch_id' => isset($validated['branch_id']) ? (int) $validated['branch_id'] : null,
                ],
                $request->user()
            );

            return redirect()->route('admin.invitations.index')
                ->with('success', "Official invitation sent successfully to {$result['invitation']->email}.");
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function resend(Invitation $invitation, Request $request): RedirectResponse
    {
        try {
            $this->invitationService->resendInvitation($invitation, $request->user());

            return back()->with('success', "A fresh invitation email has been dispatched to {$invitation->email}.");
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function revoke(Invitation $invitation, Request $request): RedirectResponse
    {
        try {
            $this->invitationService->revokeInvitation($invitation, $request->user());

            return back()->with('success', "The invitation for {$invitation->email} was successfully revoked.");
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    private function authorizeInvitationList(?User $user): void
    {
        abort_unless($user instanceof User, 403);
        if ($user->isAdmin()) {
            return;
        }

        abort_unless(app(BusinessAccessService::class)->activeMemberships($user)->contains(
            fn ($membership): bool => $membership->role === BusinessAccessService::OWNER
                && $membership->branch_id === null
        ), 403);
    }
}
