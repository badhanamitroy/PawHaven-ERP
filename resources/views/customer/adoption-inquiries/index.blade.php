<x-layouts::app :title="__('Adoption Cases & Inquiries')">
    <div class="flex flex-col gap-6 max-w-6xl mx-auto">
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

        <header class="cp-card" style="padding:24px 28px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
            <div>
                <div style="font-size:12px;font-weight:600;color:#5B6460;text-transform:uppercase;letter-spacing:.06em">
                    <a href="{{ route('dashboard') }}" style="color:#17603F;text-decoration:none">My Dashboard</a> &bull; Coordinator-Mediated Adoptions
                </div>
                <h1 style="margin:6px 0 4px;font-size:26px;font-weight:700;letter-spacing:-.02em;color:#173F32">
                    Adoption Inquiries &amp; Case Coordination
                </h1>
                <p style="margin:0;font-size:14px;color:#5B6460">
                    All adoption communication is privately mediated by an assigned PawHaven Branch Coordinator and overseen by Central Admin.
                </p>
            </div>
            <a class="cp-btn cp-btn-primary" href="{{ route('listings.index', ['type' => 'adoption']) }}">
                Browse Adoption Posts &rarr;
            </a>
        </header>

        {{-- Filter Tabs --}}
        <div class="flex flex-wrap gap-2">
            <a
                href="{{ route('customer.adoption-inquiries.index') }}"
                class="px-3.5 py-2 rounded-xl text-xs font-semibold border transition-colors {{ $tab === 'all' ? 'bg-[#245C45] text-white border-[#245C45]' : 'bg-white text-[#173F32] border-[#202820]/15 hover:bg-[#FAF8F2]' }}"
            >
                All ({{ $counts['received'] + $counts['sent'] }})
            </a>
            <a
                href="{{ route('customer.adoption-inquiries.index', ['tab' => 'received']) }}"
                class="px-3.5 py-2 rounded-xl text-xs font-semibold border transition-colors {{ $tab === 'received' ? 'bg-[#245C45] text-white border-[#245C45]' : 'bg-white text-[#173F32] border-[#202820]/15 hover:bg-[#FAF8F2]' }}"
            >
                Applications on My Posts ({{ $counts['received'] }})
            </a>
            <a
                href="{{ route('customer.adoption-inquiries.index', ['tab' => 'sent']) }}"
                class="px-3.5 py-2 rounded-xl text-xs font-semibold border transition-colors {{ $tab === 'sent' ? 'bg-[#245C45] text-white border-[#245C45]' : 'bg-white text-[#173F32] border-[#202820]/15 hover:bg-[#FAF8F2]' }}"
            >
                My Applications ({{ $counts['sent'] }})
            </a>
        </div>

        @if ($tab !== 'sent')
            <section class="cp-card cp-sec">
                <div class="cp-sh">
                    <div>
                        <h2>Applications Received on My Posts ({{ $receivedInquiries->count() }})</h2>
                        <p>Coordinate privately with your assigned PawHaven coordinator regarding each application.</p>
                    </div>
                </div>

                @if ($receivedInquiries->isEmpty())
                    <div class="cp-empty">
                        <b>No applications received yet.</b>
                        <span>When a member applies for one of your published posts, a coordinated case will appear here.</span>
                    </div>
                @else
                    <div class="divide-y divide-[#202820]/10">
                        @foreach ($receivedInquiries as $inquiry)
                            @php
                                $lastMsg = $inquiry->ownerMessages->last();
                                $badgeClass = match ($inquiry->status) {
                                    \App\Enums\AdoptionInquiryStatus::Accepted => 'cp-badge-approved',
                                    \App\Enums\AdoptionInquiryStatus::Reviewing, \App\Enums\AdoptionInquiryStatus::Coordinating, \App\Enums\AdoptionInquiryStatus::Recommended => 'cp-badge-review',
                                    \App\Enums\AdoptionInquiryStatus::Declined, \App\Enums\AdoptionInquiryStatus::Withdrawn, \App\Enums\AdoptionInquiryStatus::Closed => 'cp-badge-danger',
                                    default => 'cp-badge-pending',
                                };
                            @endphp
                            <div class="py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                <div class="flex items-start gap-3 min-w-0">
                                    <div class="w-12 h-12 rounded-xl overflow-hidden bg-[#FAF8F2] border border-[#202820]/10 shrink-0 flex items-center justify-center font-bold text-[#245C45]">
                                        @if ($inquiry->petListing?->images?->isNotEmpty())
                                            <img src="{{ $inquiry->petListing->images->first()->url() }}" alt="{{ $inquiry->petListing->title }}" class="w-full h-full object-cover">
                                        @else
                                            {{ strtoupper(substr($inquiry->petListing?->title ?? 'P', 0, 1)) }}
                                        @endif
                                    </div>
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-xs font-bold text-[#245C45]">{{ $inquiry->inquiry_number }}</span>
                                            <span class="cp-badge {{ $badgeClass }}">{{ ucfirst($inquiry->status->value) }}</span>
                                            <span class="text-xs text-[#5B6460]">
                                                Coordinator: {{ $inquiry->assignedCoordinator?->name ?? 'Pending Assignment' }}
                                                @if($inquiry->branch) &middot; {{ $inquiry->branch->name }} @endif
                                            </span>
                                        </div>
                                        <div class="font-semibold text-sm text-[#101814] mt-0.5 truncate">
                                            {{ $inquiry->petListing?->title ?? 'Adoption Listing' }}
                                        </div>
                                        @if ($lastMsg)
                                            <p class="text-xs text-[#5B6460] mt-1 truncate max-w-2xl">
                                                <strong>{{ $lastMsg->sender?->name }}:</strong> {{ Str::limit($lastMsg->body, 110) }}
                                            </p>
                                        @endif
                                    </div>
                                </div>
                                <div class="flex items-center gap-3 shrink-0">
                                    <span class="text-xs text-[#5B6460]">
                                        {{ $inquiry->last_message_at?->diffForHumans() ?? $inquiry->created_at?->diffForHumans() }}
                                    </span>
                                    <a href="{{ route('customer.adoption-inquiries.show', $inquiry) }}" class="cp-btn cp-btn-primary">
                                        Coordinator Channel &rarr;
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        @endif

        @if ($tab !== 'received')
            <section class="cp-card cp-sec">
                <div class="cp-sh">
                    <div>
                        <h2>My Adoption Applications ({{ $submittedInquiries->count() }})</h2>
                        <p>Track your applications and message your assigned PawHaven coordinator.</p>
                    </div>
                </div>

                @if ($submittedInquiries->isEmpty())
                    <div class="cp-empty">
                        <b>You haven't submitted any adoption applications yet.</b>
                        <span>Explore published adoption posts to submit an application.</span>
                    </div>
                @else
                    <div class="divide-y divide-[#202820]/10">
                        @foreach ($submittedInquiries as $inquiry)
                            @php
                                $lastMsg = $inquiry->applicantMessages->last();
                                $badgeClass = match ($inquiry->status) {
                                    \App\Enums\AdoptionInquiryStatus::Accepted => 'cp-badge-approved',
                                    \App\Enums\AdoptionInquiryStatus::Reviewing, \App\Enums\AdoptionInquiryStatus::Coordinating, \App\Enums\AdoptionInquiryStatus::Recommended => 'cp-badge-review',
                                    \App\Enums\AdoptionInquiryStatus::Declined, \App\Enums\AdoptionInquiryStatus::Withdrawn, \App\Enums\AdoptionInquiryStatus::Closed => 'cp-badge-danger',
                                    default => 'cp-badge-pending',
                                };
                            @endphp
                            <div class="py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                <div class="flex items-start gap-3 min-w-0">
                                    <div class="w-12 h-12 rounded-xl overflow-hidden bg-[#FAF8F2] border border-[#202820]/10 shrink-0 flex items-center justify-center font-bold text-[#245C45]">
                                        @if ($inquiry->petListing?->images?->isNotEmpty())
                                            <img src="{{ $inquiry->petListing->images->first()->url() }}" alt="{{ $inquiry->petListing->title }}" class="w-full h-full object-cover">
                                        @else
                                            {{ strtoupper(substr($inquiry->petListing?->title ?? 'P', 0, 1)) }}
                                        @endif
                                    </div>
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-xs font-bold text-[#245C45]">{{ $inquiry->inquiry_number }}</span>
                                            <span class="cp-badge {{ $badgeClass }}">{{ ucfirst($inquiry->status->value) }}</span>
                                            <span class="text-xs text-[#5B6460]">
                                                Coordinator: {{ $inquiry->assignedCoordinator?->name ?? 'Pending Assignment' }}
                                                @if($inquiry->branch) &middot; {{ $inquiry->branch->name }} @endif
                                            </span>
                                        </div>
                                        <div class="font-semibold text-sm text-[#101814] mt-0.5 truncate">
                                            {{ $inquiry->petListing?->title ?? 'Adoption Listing' }}
                                        </div>
                                        @if ($lastMsg)
                                            <p class="text-xs text-[#5B6460] mt-1 truncate max-w-2xl">
                                                <strong>{{ $lastMsg->sender?->name }}:</strong> {{ Str::limit($lastMsg->body, 110) }}
                                            </p>
                                        @endif
                                    </div>
                                </div>
                                <div class="flex items-center gap-3 shrink-0">
                                    <span class="text-xs text-[#5B6460]">
                                        {{ $inquiry->last_message_at?->diffForHumans() ?? $inquiry->created_at?->diffForHumans() }}
                                    </span>
                                    <a href="{{ route('customer.adoption-inquiries.show', $inquiry) }}" class="cp-btn cp-btn-primary">
                                        Coordinator Channel &rarr;
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        @endif
    </div>
</x-layouts::app>
