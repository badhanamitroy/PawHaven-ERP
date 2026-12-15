<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdoptionInquiryStatus;
use App\Http\Controllers\Controller;
use App\Models\AdoptionCaseNote;
use App\Models\AdoptionInquiry;
use App\Models\AdoptionInquiryMessage;
use App\Models\Branch;
use App\Models\BusinessMembership;
use App\Models\User;
use App\Services\AdoptionCaseService;
use App\Services\BusinessAccessService;
use App\Services\InAppNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdoptionCaseController extends Controller
{
    public function __construct(
        private readonly BusinessAccessService $businessAccess,
        private readonly AdoptionCaseService $caseService,
        private readonly InAppNotificationService $notifications,
    ) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $isCentralAdmin = $this->businessAccess->isShopOwner($user);
        $isBranchManager = $user->isStaff() && $this->businessAccess->activeMemberships($user)->contains(
            fn (BusinessMembership $m): bool => $m->role === BusinessAccessService::MANAGER && $m->branch_id !== null
        );

        abort_unless($isCentralAdmin || $isBranchManager, 403, 'Access denied. Adoption case coordination privileges required.');

        $query = AdoptionInquiry::query()
            ->with(['petListing.petCategory', 'branch', 'assignedCoordinator', 'applicant'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id');

        if (! $isCentralAdmin) {
            $branchIds = $this->businessAccess->activeMemberships($user)
                ->where('role', BusinessAccessService::MANAGER)
                ->pluck('branch_id')
                ->filter()
                ->values()
                ->all();

            $query->whereIn('branch_id', $branchIds === [] ? [-1] : $branchIds);
        } else {
            if ($branchId = $request->query('branch_id')) {
                $query->where('branch_id', (int) $branchId);
            }
            if ($coordinatorId = $request->query('coordinator_id')) {
                $query->where('assigned_coordinator_id', (int) $coordinatorId);
            }
        }

        if ($status = $request->query('status')) {
            if ($enum = AdoptionInquiryStatus::tryFrom((string) $status)) {
                $query->where('status', $enum->value);
            }
        }

        if ($dateFrom = $request->query('date_from')) {
            $query->whereDate('created_at', '>=', (string) $dateFrom);
        }
        if ($dateTo = $request->query('date_to')) {
            $query->whereDate('created_at', '<=', (string) $dateTo);
        }

        $cases = $query->paginate(15)->withQueryString();

        return view('admin.adoption-cases.index', [
            'cases' => $cases,
            'isCentralAdmin' => $isCentralAdmin,
            'branches' => Branch::query()->orderBy('name')->get(),
            'coordinators' => $this->caseService->eligibleCoordinators(),
            'statuses' => AdoptionInquiryStatus::cases(),
        ]);
    }

    public function show(Request $request, AdoptionInquiry $inquiry): View
    {
        Gate::authorize('view', $inquiry);

        /** @var User $user */
        $user = $request->user();
        $isCentralAdmin = $this->businessAccess->isShopOwner($user);
        abort_unless($isCentralAdmin || Gate::forUser($user)->allows('coordinate', $inquiry), 403);

        $inquiry->load([
            'petListing.images',
            'petListing.seller',
            'petListing.petCategory',
            'branch',
            'assignedCoordinator',
            'applicant',
            'recommendedBy',
            'decidedBy',
            'assignments.previousCoordinator',
            'assignments.newCoordinator',
            'assignments.assignedBy',
            'notes.author',
        ]);

        $ownerMessages = $inquiry->messages()
            ->where('channel', AdoptionInquiryMessage::CHANNEL_OWNER)
            ->with('sender')
            ->get();

        $applicantMessages = $inquiry->messages()
            ->where('channel', AdoptionInquiryMessage::CHANNEL_APPLICANT)
            ->with('sender')
            ->get();

        return view('admin.adoption-cases.show', [
            'inquiry' => $inquiry,
            'isCentralAdmin' => $isCentralAdmin,
            'ownerMessages' => $ownerMessages,
            'applicantMessages' => $applicantMessages,
            'eligibleCoordinators' => $this->caseService->eligibleCoordinators($inquiry->company_id, $inquiry->branch_id),
        ]);
    }

    public function replyChannel(Request $request, AdoptionInquiry $inquiry): RedirectResponse
    {
        $validated = $request->validate([
            'channel' => ['required', 'string', Rule::in([
                AdoptionInquiryMessage::CHANNEL_OWNER,
                AdoptionInquiryMessage::CHANNEL_APPLICANT,
            ])],
            'body' => ['required', 'string', 'max:2000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $channel = (string) $validated['channel'];
        Gate::authorize('replyChannel', [$inquiry, $channel]);

        $senderRole = $this->businessAccess->isShopOwner($user) ? 'central_admin' : 'coordinator';
        $message = $inquiry->addChannelMessage($user, $channel, (string) $validated['body'], $senderRole);

        $this->notifications->notifyAdoptionChannelMessage($inquiry, $message, $user);

        return redirect()
            ->route('admin.adoption-cases.show', $inquiry)
            ->with('success', 'Message sent on '.($channel === AdoptionInquiryMessage::CHANNEL_OWNER ? 'Owner' : 'Applicant').' channel.');
    }

    public function relayMessage(Request $request, AdoptionInquiry $inquiry, AdoptionInquiryMessage $message): RedirectResponse
    {
        abort_unless((int) $message->adoption_inquiry_id === (int) $inquiry->id, 404);

        $targetChannel = $message->channel === AdoptionInquiryMessage::CHANNEL_OWNER
            ? AdoptionInquiryMessage::CHANNEL_APPLICANT
            : AdoptionInquiryMessage::CHANNEL_OWNER;

        Gate::authorize('replyChannel', [$inquiry, $targetChannel]);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $senderRole = $this->businessAccess->isShopOwner($user) ? 'central_admin' : 'coordinator';

        $relayed = $inquiry->addChannelMessage(
            $user,
            $targetChannel,
            (string) $validated['body'],
            $senderRole,
            $message->id,
        );

        $this->notifications->notifyAdoptionChannelMessage($inquiry, $relayed, $user);

        return redirect()
            ->route('admin.adoption-cases.show', $inquiry)
            ->with('success', 'Relayed update sent through coordinator channel.');
    }

    public function storeNote(Request $request, AdoptionInquiry $inquiry): RedirectResponse
    {
        Gate::authorize('addInternalNote', $inquiry);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $note = new AdoptionCaseNote(['body' => trim((string) $validated['body'])]);
        $note->adoption_inquiry_id = $inquiry->id;
        $note->author_user_id = $user->id;
        $note->save();

        return redirect()
            ->route('admin.adoption-cases.show', $inquiry)
            ->with('success', 'Internal case note added.');
    }

    public function updateProgress(Request $request, AdoptionInquiry $inquiry): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in([
                AdoptionInquiryStatus::Reviewing->value,
                AdoptionInquiryStatus::Coordinating->value,
            ])],
        ]);

        /** @var User $user */
        $user = $request->user();
        $this->caseService->updateCoordinationProgress(
            $inquiry,
            AdoptionInquiryStatus::from((string) $validated['status']),
            $user,
        );

        return redirect()
            ->route('admin.adoption-cases.show', $inquiry)
            ->with('success', 'Case coordination status updated.');
    }

    public function recommend(Request $request, AdoptionInquiry $inquiry): RedirectResponse
    {
        $validated = $request->validate([
            'recommended_outcome' => ['required', 'string', Rule::in(['accept', 'decline'])],
            'recommendation_note' => ['required', 'string', 'max:1000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $this->caseService->recordRecommendation(
            $inquiry,
            (string) $validated['recommended_outcome'],
            (string) $validated['recommendation_note'],
            $user,
        );

        return redirect()
            ->route('admin.adoption-cases.show', $inquiry)
            ->with('success', 'Recommendation submitted to Central Admin.');
    }

    public function assignCoordinator(Request $request, AdoptionInquiry $inquiry): RedirectResponse
    {
        $validated = $request->validate([
            'coordinator_id' => ['nullable', 'integer', 'exists:users,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $newCoordinator = ! empty($validated['coordinator_id'])
            ? User::query()->findOrFail((int) $validated['coordinator_id'])
            : null;

        $this->caseService->reassignCoordinator(
            $inquiry,
            $newCoordinator,
            $user,
            $validated['reason'] ?? null,
        );

        return redirect()
            ->route('admin.adoption-cases.show', $inquiry)
            ->with('success', 'Case coordinator assignment updated.');
    }

    public function decide(Request $request, AdoptionInquiry $inquiry): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'string', Rule::in([
                AdoptionInquiryStatus::Accepted->value,
                AdoptionInquiryStatus::Declined->value,
                AdoptionInquiryStatus::Closed->value,
            ])],
            'decision_note' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $this->caseService->decideCase(
            $inquiry,
            AdoptionInquiryStatus::from((string) $validated['decision']),
            $user,
            $validated['decision_note'] ?? null,
        );

        return redirect()
            ->route('admin.adoption-cases.show', $inquiry)
            ->with('success', 'Final case decision recorded.');
    }
}
