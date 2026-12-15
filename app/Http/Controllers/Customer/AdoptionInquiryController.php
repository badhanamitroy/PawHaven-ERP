<?php

namespace App\Http\Controllers\Customer;

use App\Enums\AdoptionInquiryStatus;
use App\Http\Controllers\Controller;
use App\Models\AdoptionInquiry;
use App\Models\AdoptionInquiryMessage;
use App\Models\User;
use App\Services\InAppNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdoptionInquiryController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tab = (string) $request->query('tab', 'all');

        if ($user->isCustomer()) {
            $section = $tab === 'sent' ? 'inquiries-sent' : 'inquiries-received';

            return redirect()->to(route('dashboard').'#'.$section);
        }

        $receivedQuery = AdoptionInquiry::query()
            ->forOwner($user)
            ->with(['petListing.images', 'assignedCoordinator', 'branch', 'ownerMessages.sender'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id');

        $submittedQuery = AdoptionInquiry::query()
            ->forApplicant($user)
            ->with(['petListing.images', 'assignedCoordinator', 'branch', 'applicantMessages.sender'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id');

        $receivedInquiries = ($tab === 'sent') ? collect() : $receivedQuery->get();
        $submittedInquiries = ($tab === 'received') ? collect() : $submittedQuery->get();

        return view('customer.adoption-inquiries.index', [
            'tab' => $tab,
            'receivedInquiries' => $receivedInquiries,
            'submittedInquiries' => $submittedInquiries,
            'counts' => [
                'received' => AdoptionInquiry::query()->forOwner($user)->count(),
                'sent' => AdoptionInquiry::query()->forApplicant($user)->count(),
            ],
        ]);
    }

    public function show(Request $request, AdoptionInquiry $inquiry): View
    {
        Gate::authorize('view', $inquiry);

        /** @var User $user */
        $user = $request->user();
        $isOwner = $inquiry->isOwnedBy($user);
        $channel = $isOwner
            ? AdoptionInquiryMessage::CHANNEL_OWNER
            : AdoptionInquiryMessage::CHANNEL_APPLICANT;

        Gate::authorize('viewChannel', [$inquiry, $channel]);

        $inquiry->load([
            'petListing.images',
            'petListing.petCategory',
            'assignedCoordinator',
            'branch',
        ]);

        $messages = $inquiry->messages()
            ->where('channel', $channel)
            ->with('sender')
            ->get();

        return view('customer.adoption-inquiries.show', [
            'inquiry' => $inquiry,
            'isOwner' => $isOwner,
            'channel' => $channel,
            'messages' => $messages,
        ]);
    }

    public function reply(Request $request, AdoptionInquiry $inquiry): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $isOwner = $inquiry->isOwnedBy($user);
        $channel = $isOwner
            ? AdoptionInquiryMessage::CHANNEL_OWNER
            : AdoptionInquiryMessage::CHANNEL_APPLICANT;

        Gate::authorize('replyChannel', [$inquiry, $channel]);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $senderRole = $isOwner ? 'owner' : 'applicant';
        $message = $inquiry->addChannelMessage($user, $channel, (string) $validated['body'], $senderRole);

        app(InAppNotificationService::class)->notifyAdoptionChannelMessage($inquiry, $message, $user);

        return redirect()
            ->route('customer.adoption-inquiries.show', $inquiry)
            ->with('success', 'Your message has been sent to the PawHaven coordinator.');
    }

    public function updateStatus(Request $request, AdoptionInquiry $inquiry): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in([
                AdoptionInquiryStatus::Reviewing->value,
                AdoptionInquiryStatus::Coordinating->value,
                AdoptionInquiryStatus::Recommended->value,
                AdoptionInquiryStatus::Accepted->value,
                AdoptionInquiryStatus::Declined->value,
                AdoptionInquiryStatus::Withdrawn->value,
                AdoptionInquiryStatus::Closed->value,
            ])],
        ]);

        $nextStatus = AdoptionInquiryStatus::from((string) $validated['status']);

        /** @var User $user */
        $user = $request->user();
        $inquiry->transitionStatus($user, $nextStatus);

        app(InAppNotificationService::class)->notifyAdoptionCaseDecision($inquiry);

        return redirect()
            ->route('customer.adoption-inquiries.show', $inquiry)
            ->with('success', 'Application status updated to '.ucfirst($nextStatus->value).'.');
    }

    public function requestWithdrawal(Request $request, AdoptionInquiry $inquiry): RedirectResponse
    {
        Gate::authorize('requestOwnerWithdrawal', $inquiry);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $inquiry->owner_withdrawal_requested_at = now()->toImmutable();
        $inquiry->owner_withdrawal_note = isset($validated['reason']) ? trim((string) $validated['reason']) ?: null : null;
        $inquiry->save();

        return redirect()
            ->route('customer.adoption-inquiries.show', $inquiry)
            ->with('success', 'Your withdrawal request has been recorded for the coordinator and Central Admin.');
    }
}
