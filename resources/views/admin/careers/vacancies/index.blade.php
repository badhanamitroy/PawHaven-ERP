@extends('layouts.admin')

@section('title', 'Careers vacancies')

@section('content')
@php
    $pageItems = $vacancies->getCollection();
    $counts = [
        'all' => $pageItems->count(),
        'published' => $pageItems->where('status', 'published')->count(),
        'draft' => $pageItems->where('status', 'draft')->count(),
        'closed' => $pageItems->where('status', 'closed')->count(),
        'archived' => $pageItems->where('status', 'archived')->count(),
    ];
@endphp

<main
    class="ph-main"
    x-data="{
        tab: 'all',
        counts: {{ Js::from($counts) }},
        get visibleCount() {
            return this.counts[this.tab] ?? 0;
        }
    }"
>
    <style>
        .vc-card { padding: 20px 24px; display: flex; align-items: center; gap: 20px; flex-wrap: wrap; }
        .vc-url { display: inline-flex; align-items: center; gap: 8px; margin-top: 8px; font-size: 12.5px; color: #5B6460; flex-wrap: wrap; }
        .vc-url code { font-family: ui-monospace, Menlo, monospace; background: #F4F6F5; padding: 3px 8px; border-radius: 6px; word-break: break-all; color: #1B2420; }
        .vc-cp { min-height: 36px; padding: 0 10px; border: 0; background: transparent; color: #17603F; font: inherit; font-size: 12.5px; font-weight: 600; cursor: pointer; border-radius: 6px; }
        .vc-cp:hover { background: #EEF5F0; }
        .vc-cp:focus-visible { outline: 2px solid #17603F; outline-offset: 2px; }
    </style>

    {{-- Header --}}
    <header class="ph-header">
        <div class="ph-header-title">
            <div class="ph-crumb">Careers &amp; access / Careers recruitment</div>
            <h1 class="ph-h1">Careers vacancies</h1>
            <div class="ph-sub">Publish and manage public job circulars.</div>
        </div>
        <a href="{{ route('admin.careers.vacancies.create') }}" class="ph-btn ph-btn-primary">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                <path d="M12 5v14M5 12h14"/>
            </svg>
            <span>Create vacancy</span>
        </a>
    </header>

    {{-- Filter Tabs --}}
    <div class="ph-tabs" role="tablist" aria-label="Vacancy status filter">
        @foreach(['all' => 'All', 'published' => 'Published', 'draft' => 'Draft', 'closed' => 'Closed'] as $key => $label)
            <button
                type="button"
                class="ph-tab"
                role="tab"
                :aria-selected="String(tab === '{{ $key }}')"
                @click="tab = '{{ $key }}'"
            >
                {{ $label }}<span>{{ $counts[$key] }}</span>
            </button>
        @endforeach
        @if($counts['archived'] > 0)
            <button
                type="button"
                class="ph-tab"
                role="tab"
                :aria-selected="String(tab === 'archived')"
                @click="tab = 'archived'"
            >
                Archived<span>{{ $counts['archived'] }}</span>
            </button>
        @endif
    </div>

    {{-- Vacancy Cards List --}}
    @if($vacancies->isEmpty())
        <section class="card ph-empty">
            <div style="font-weight:600;font-size:16px;color:#101814">No vacancies yet</div>
            <div style="font-size:13px;color:#5B6460;margin:4px 0 16px">Create your first job circular to start receiving applications.</div>
            <a href="{{ route('admin.careers.vacancies.create') }}" class="ph-btn ph-btn-primary">+ Create vacancy</a>
        </section>
    @else
        <div style="display:flex;flex-direction:column;gap:12px" x-show="visibleCount > 0">
            @foreach($vacancies as $vacancy)
                @php
                    $badgeClass = match($vacancy->status) {
                        'published' => 'ph-badge-success',
                        'draft' => 'ph-badge-warning',
                        default => 'ph-badge-neutral',
                    };
                    $positionLabel = $vacancy->position_type === 'manager' ? 'Branch Manager' : 'Seller / Sales Associate';
                    $publicUrl = route('careers.show', $vacancy->slug);
                @endphp
                <article
                    class="card vc-card"
                    x-show="tab === 'all' || tab === '{{ $vacancy->status }}'"
                >
                    <div style="flex:1;min-width:260px">
                        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                            <h2 style="margin:0;font-size:17px;font-weight:700;color:#101814">{{ $vacancy->title }}</h2>
                            <span class="ph-badge {{ $badgeClass }}">{{ ucfirst($vacancy->status) }}</span>
                        </div>
                        <div style="font-size:13.5px;color:#46504A;margin-top:4px">
                            {{ $positionLabel }}
                            &middot; {{ $vacancy->openings }} {{ \Illuminate\Support\Str::plural('opening', $vacancy->openings) }}
                            &middot; {{ $vacancy->applications_count }} {{ \Illuminate\Support\Str::plural('application', $vacancy->applications_count) }}
                            @if($vacancy->application_deadline)
                                &middot; Closes {{ $vacancy->application_deadline->format('d M Y') }}
                            @endif
                        </div>

                        @if($vacancy->status === 'published')
                            <div class="vc-url">
                                <span>Public URL</span>
                                <code>{{ $publicUrl }}</code>
                                <button
                                    type="button"
                                    class="vc-cp career-copy-url"
                                    data-url="{{ $publicUrl }}"
                                    aria-label="Copy public URL for {{ $vacancy->title }}"
                                >
                                    Copy
                                </button>
                            </div>
                        @endif
                    </div>

                    <div style="display:flex;gap:8px;flex-wrap:wrap">
                        <a
                            href="{{ route('admin.careers.applications.index', ['vacancy' => $vacancy->id]) }}"
                            class="ph-btn ph-btn-secondary"
                            aria-label="Applications for {{ $vacancy->title }}"
                        >
                            Applications
                        </a>
                        <a
                            href="{{ route('admin.careers.vacancies.edit', $vacancy) }}"
                            class="ph-btn ph-btn-secondary"
                            aria-label="Edit {{ $vacancy->title }}"
                        >
                            Edit
                        </a>
                    </div>
                </article>
            @endforeach
        </div>

        {{-- Tab-filtered empty state --}}
        <section class="card ph-empty" x-show="visibleCount === 0" x-cloak>
            <div style="font-weight:600;font-size:16px;color:#101814" x-text="'No ' + tab + ' vacancies'"></div>
            <div style="font-size:13px;color:#5B6460;margin:4px 0 16px">Switch tabs to view other job circulars.</div>
            <button type="button" class="ph-btn ph-btn-secondary" @click="tab = 'all'">Show all vacancies</button>
        </section>

        @if($vacancies->hasPages())
            <div class="card" style="padding:14px 20px">
                {{ $vacancies->links() }}
            </div>
        @endif
    @endif
</main>

<script>
    (function () {
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.career-copy-url');
            if (!btn) return;
            var url = btn.getAttribute('data-url') || '';
            var onDone = function () {
                btn.textContent = 'Copied';
                setTimeout(function () { btn.textContent = 'Copy'; }, 1500);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(onDone, function () { btn.textContent = 'Press Ctrl+C'; });
            } else {
                btn.textContent = 'Press Ctrl+C';
            }
        });
    })();
</script>
@endsection
