<x-layouts::app :title="__('My Adoption & Rehoming Posts')">
    <div class="flex flex-col gap-6 max-w-6xl mx-auto">
        {{-- Flash Messages --}}
        @if (session('success'))
            <div role="status" class="cp-card" style="padding:14px 18px;border-color:#B4DFCA;background:#E3F3E9;color:#14573A;font-size:14px;font-weight:600">
                {{ session('success') }}
            </div>
        @endif
        @if (session('error'))
            <div role="alert" class="cp-card" style="padding:14px 18px;border-color:#F7C7C3;background:#FDECEA;color:#9B1C12;font-size:14px;font-weight:600">
                {{ session('error') }}
            </div>
        @endif

        {{-- Header --}}
        <header class="cp-card" style="padding:24px 28px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
            <div>
                <div style="font-size:12px;font-weight:600;color:#5B6460;text-transform:uppercase;letter-spacing:.06em">
                    <a href="{{ route('dashboard') }}" style="color:#17603F;text-decoration:none">My Dashboard</a> &bull; Adoption &amp; Rehoming
                </div>
                <h1 style="margin:6px 0 4px;font-size:26px;font-weight:700;letter-spacing:-.02em;color:#173F32">
                    My Adoption &amp; Rehoming Posts
                </h1>
                <p style="margin:0;font-size:14px;color:#5B6460">
                    Submit ethical adoption, rescue, or rehoming posts. Posts are reviewed by an administrator before going live.
                </p>
            </div>
            <a class="cp-btn cp-btn-primary" href="{{ route('customer.adoptions.create') }}">
                + Submit Adoption / Rehoming Post
            </a>
        </header>

        {{-- Status Filter Tabs --}}
        <div class="flex flex-wrap gap-2">
            @php
                $tabs = [
                    'all' => 'All (' . $counts['all'] . ')',
                    'published' => 'Published (' . $counts['published'] . ')',
                    'pending' => 'Pending Review (' . $counts['pending'] . ')',
                    'draft' => 'Draft (' . $counts['draft'] . ')',
                    'rejected' => 'Rejected (' . $counts['rejected'] . ')',
                    'paused' => 'Paused (' . $counts['paused'] . ')',
                    'completed' => 'Completed (' . $counts['completed'] . ')',
                ];
            @endphp
            @foreach ($tabs as $key => $label)
                <a
                    href="{{ route('customer.adoptions.index', $key === 'all' ? [] : ['status' => $key]) }}"
                    class="px-3.5 py-2 rounded-xl text-xs font-semibold border transition-colors {{ $currentFilter === $key ? 'bg-[#245C45] text-white border-[#245C45]' : 'bg-white text-[#173F32] border-[#202820]/15 hover:bg-[#FAF8F2]' }}"
                >
                    {{ $label }}
                </a>
            @endforeach
        </div>

        {{-- Listings Table / Cards --}}
        <section class="cp-card cp-sec">
            @if ($listings->isEmpty())
                <div class="cp-empty">
                    <b>No adoption or rehoming posts found.</b>
                    <span>Create a post with clear pet details and photos to submit it for community moderation.</span><br>
                    <a class="cp-btn cp-btn-primary" href="{{ route('customer.adoptions.create') }}">+ Submit Adoption / Rehoming Post</a>
                </div>
            @else
                <div style="overflow-x:auto">
                    <table class="cp-table">
                        <thead>
                            <tr>
                                <th>Pet</th>
                                <th>Type &amp; Category</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th style="text-align:right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($listings as $listing)
                                @php
                                    $badgeClass = match ($listing->status) {
                                        \App\Enums\PetListingStatus::Published => 'cp-badge-approved',
                                        \App\Enums\PetListingStatus::PendingReview => 'cp-badge-review',
                                        \App\Enums\PetListingStatus::Rejected, \App\Enums\PetListingStatus::Removed => 'cp-badge-danger',
                                        default => 'cp-badge-pending',
                                    };
                                    $latestNote = $listing->moderationActions->first()?->note;
                                @endphp
                                <tr>
                                    <td>
                                        <div style="display:flex;align-items:center;gap:12px">
                                            <div style="width:48px;height:48px;border-radius:10px;overflow:hidden;background:#FAF8F2;border:1px solid rgba(32,40,32,.1);flex-shrink:0;display:flex;align-items:center;justify-content:center;font-weight:700;color:#245C45">
                                                @if ($listing->images->isNotEmpty())
                                                    <img src="{{ $listing->images->first()->url() }}" alt="{{ $listing->title }}" style="width:100%;height:100%;object-fit:cover">
                                                @else
                                                    {{ strtoupper(substr($listing->title, 0, 1)) }}
                                                @endif
                                            </div>
                                            <div>
                                                <div style="font-weight:600;color:#101814">{{ $listing->title }}</div>
                                                <div style="font-size:12px;color:#5B6460">{{ $listing->location }}</div>
                                                @if ($listing->status === \App\Enums\PetListingStatus::Rejected && $latestNote)
                                                    <div style="font-size:12px;color:#9B1C12;margin-top:3px">
                                                        <strong>Feedback:</strong> {{ $latestNote }}
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div style="font-weight:600;color:#173F32">{{ ucfirst($listing->listing_type->value) }}</div>
                                        <div style="font-size:12px;color:#5B6460">{{ $listing->petCategory?->name ?? 'General' }}</div>
                                    </td>
                                    <td>
                                        <span class="cp-badge {{ $badgeClass }}">
                                            {{ ucfirst(str_replace('_', ' ', $listing->status->value)) }}
                                        </span>
                                    </td>
                                    <td style="color:#5B6460">{{ $listing->created_at?->format('d M Y') }}</td>
                                    <td style="text-align:right;white-space:nowrap">
                                        <div style="display:inline-flex;align-items:center;gap:8px;flex-wrap:wrap;justify-content:flex-end">
                                            @if ($listing->status !== \App\Enums\PetListingStatus::Removed)
                                                <a href="{{ route('customer.adoptions.edit', $listing) }}" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-[#FAF8F2] text-[#173F32] border border-[#202820]/15 hover:bg-white">
                                                    Edit / Manage
                                                </a>
                                            @endif
                                            @if ($listing->status === \App\Enums\PetListingStatus::Published)
                                                <a href="{{ route('listings.show', $listing) }}" target="_blank" class="px-3 py-1.5 rounded-lg text-xs font-semibold text-[#245C45] hover:underline">
                                                    View Public &rarr;
                                                </a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($listings->hasPages())
                    <div class="mt-4">
                        {{ $listings->links() }}
                    </div>
                @endif
            @endif
        </section>
    </div>
</x-layouts::app>
