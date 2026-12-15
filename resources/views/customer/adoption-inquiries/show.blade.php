<x-layouts::app :title="__('Coordinator Adoption Channel')">
    @php
        $listing = $inquiry->petListing;
        $badgeClass = match ($inquiry->status) {
            \App\Enums\AdoptionInquiryStatus::Accepted => 'cp-badge-approved',
            \App\Enums\AdoptionInquiryStatus::Reviewing, \App\Enums\AdoptionInquiryStatus::Coordinating, \App\Enums\AdoptionInquiryStatus::Recommended => 'cp-badge-review',
            \App\Enums\AdoptionInquiryStatus::Declined, \App\Enums\AdoptionInquiryStatus::Withdrawn, \App\Enums\AdoptionInquiryStatus::Closed => 'cp-badge-danger',
            default => 'cp-badge-pending',
        };
    @endphp

    <div class="flex flex-col gap-6 max-w-5xl mx-auto">
        @if (session('success'))
            <div role="status" class="cp-card" style="padding:14px 18px;border-color:#B4DFCA;background:#E3F3E9;color:#14573A;font-size:14px;font-weight:600">
                {{ session('success') }}
            </div>
        @endif
        @if (session('info'))
            <div role="status" class="cp-card" style="padding:14px 18px;border-color:#CFE8F2;background:#EDF7FC;color:#12392A;font-size:14px;font-weight:600">
                {{ session('info') }}
            </div>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-800">
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Header & Case Summary --}}
        <div class="rounded-3xl border border-[#202820]/10 bg-white p-6 sm:p-8 shadow-xs">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <div class="inline-flex items-center gap-2 text-xs font-semibold text-[#69736B] uppercase tracking-wider">
                        <a href="{{ route('dashboard') }}" class="hover:underline">My Dashboard</a>
                        <span>&bull;</span>
                        <a href="{{ route('customer.adoption-inquiries.index') }}" class="hover:underline">Adoption Inquiries</a>
                        <span>&bull;</span>
                        <span>{{ $inquiry->inquiry_number }}</span>
                    </div>
                    <h1 class="text-2xl font-bold tracking-tight text-[#173F32] mt-1">
                        {{ $listing?->title ?? 'Adoption Post' }}
                    </h1>
                    <div class="flex flex-wrap items-center gap-2 mt-2 text-xs text-[#5B6460]">
                        <span class="cp-badge {{ $badgeClass }}">{{ ucfirst($inquiry->status->value) }}</span>
                        <span>&bull;</span>
                        <span>Assigned Coordinator: <strong>{{ $inquiry->assignedCoordinator?->name ?? 'Pending Central Admin Assignment' }}</strong></span>
                        @if ($inquiry->branch)
                            <span>&bull;</span>
                            <span>Branch: {{ $inquiry->branch->name }}</span>
                        @endif
                    </div>
                </div>

                @if ($listing && $listing->status === \App\Enums\PetListingStatus::Published)
                    <a href="{{ route('listings.show', $listing) }}" target="_blank" class="px-4 py-2 rounded-xl text-xs font-semibold border border-[#202820]/15 bg-[#FAF8F2] text-[#173F32] hover:bg-white">
                        View Listing &rarr;
                    </a>
                @endif
            </div>

            <div class="mt-4 rounded-2xl border border-[#202820]/10 bg-[#FAF8F2] px-4 py-3 text-xs text-[#46504A]">
                <strong>Coordinator-Mediated Privacy:</strong> To protect both parties, all messages here are exchanged solely with your assigned PawHaven coordinator. Final adoption decisions are issued by Central Admin.
            </div>

            {{-- Customer Role Actions --}}
            @if (! $inquiry->status->isTerminal())
                <div class="mt-5 pt-5 border-t border-[#202820]/10 flex flex-wrap items-center justify-between gap-3">
                    @if ($isOwner)
                        <span class="text-xs font-semibold text-[#5B6460]">
                            @if ($inquiry->owner_withdrawal_requested_at)
                                Listing withdrawal requested on {{ $inquiry->owner_withdrawal_requested_at->format('d M Y, H:i') }}.
                            @else
                                Owner Actions:
                            @endif
                        </span>
                        @if (! $inquiry->owner_withdrawal_requested_at)
                            <form method="POST" action="{{ route('customer.adoption-inquiries.request-withdrawal', $inquiry) }}" class="flex flex-wrap items-center gap-2">
                                @csrf
                                <input type="text" name="reason" maxlength="250" placeholder="Optional reason for unavailability..." class="px-3 py-1.5 rounded-xl border border-[#202820]/15 bg-[#FAF8F2] text-xs">
                                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100">
                                    Request Withdrawal / Unavailable
                                </button>
                            </form>
                        @endif
                    @else
                        <span class="text-xs font-semibold text-[#5B6460]">Applicant Actions:</span>
                        <form method="POST" action="{{ route('customer.adoption-inquiries.status.update', $inquiry) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="withdrawn">
                            <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100">
                                Withdraw Application
                            </button>
                        </form>
                    @endif
                </div>
            @endif
        </div>

        {{-- Coordinator Communication Channel --}}
        <div class="rounded-3xl border border-[#202820]/10 bg-white p-6 sm:p-8 shadow-xs space-y-5">
            <h2 class="text-sm font-bold uppercase tracking-wider text-[#173F32]">
                {{ $isOwner ? 'Pet Owner ↔ Coordinator Channel' : 'Applicant ↔ Coordinator Channel' }} ({{ $messages->count() }})
            </h2>

            @if ($messages->isEmpty())
                <div class="cp-empty">
                    <b>No messages on this coordinator channel yet.</b>
                    <span>Send a message below to communicate with your assigned PawHaven coordinator.</span>
                </div>
            @else
                <div class="space-y-4">
                    @foreach ($messages as $msg)
                        @php($isMine = (int) $msg->sender_user_id === (int) auth()->id())
                        <div class="flex {{ $isMine ? 'justify-end' : 'justify-start' }}">
                            <div class="max-w-xl rounded-2xl px-4 py-3 text-sm {{ $isMine ? 'bg-[#245C45] text-white' : 'bg-[#FAF8F2] text-[#202820] border border-[#202820]/10' }}">
                                <div class="text-[11px] font-semibold opacity-80 mb-1">
                                    {{ $isMine ? 'You' : (($msg->sender_role === 'central_admin' ? 'Central Admin' : 'Coordinator') . ' · ' . ($msg->sender?->name ?? 'Staff')) }}
                                    &middot; {{ $msg->created_at?->format('d M Y, H:i') }}
                                </div>
                                <div class="whitespace-pre-line leading-relaxed">{{ $msg->body }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($inquiry->status->canReply())
                <form method="POST" action="{{ route('customer.adoption-inquiries.reply', $inquiry) }}" class="pt-4 border-t border-[#202820]/10 space-y-3">
                    @csrf
                    <label for="body" class="block text-xs font-bold uppercase tracking-wider text-[#173F32]">
                        Message PawHaven Coordinator
                    </label>
                    <textarea
                        name="body"
                        id="body"
                        rows="3"
                        required
                        maxlength="2000"
                        placeholder="Write a message to your assigned PawHaven coordinator..."
                        class="w-full rounded-xl border border-[#202820]/15 bg-[#FAF8F2] px-4 py-3 text-sm text-[#202820] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#245C45]"
                    >{{ old('body') }}</textarea>
                    @error('body') <span class="text-xs text-rose-600 block">{{ $message }}</span> @enderror
                    <div class="flex justify-end">
                        <button type="submit" class="px-6 py-2.5 rounded-xl text-xs font-bold uppercase tracking-wider text-white bg-[#245C45] hover:bg-[#173F32] transition-colors">
                            Send to Coordinator
                        </button>
                    </div>
                </form>
            @else
                <div class="pt-4 border-t border-[#202820]/10 text-xs font-semibold text-[#5B6460]">
                    This case is currently <strong>{{ $inquiry->status->value }}</strong> and is read-only (no further messages can be posted).
                </div>
            @endif
        </div>
    </div>
</x-layouts::app>
