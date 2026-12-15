<x-layouts::admin title="Owner Setup Wizard" breadcrumbs="Setup / Guided Setup">
    <main class="ph-main">
        <header class="ph-header">
            <div class="ph-header-title">
                <div class="ph-crumb">Business / Owner Setup Wizard</div>
                <h1 class="ph-h1">First-time store setup</h1>
                <div class="ph-sub">Step-by-step readiness checklist derived from your live configuration. Optional steps never block launch.</div>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <a href="{{ route('admin.dashboard') }}" class="ph-btn ph-btn-secondary">Back to Dashboard</a>
                @if(! $wizardState['is_dismissed'])
                    <form method="POST" action="{{ route('admin.setup-wizard.dismiss') }}" style="margin:0">
                        @csrf
                        <button type="submit" class="ph-btn ph-btn-secondary">Resume Later</button>
                    </form>
                @endif
            </div>
        </header>

        {{-- Progress Summary Card --}}
        <section class="card" style="padding:24px;display:flex;flex-direction:column;gap:14px">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
                <div>
                    <div style="font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:#5B6460;font-weight:700">Setup Readiness</div>
                    <div style="font-size:20px;font-weight:700;color:#101814;margin-top:4px">
                        {{ $wizardState['required_completed'] }} of {{ $wizardState['required_total'] }} required steps complete
                        <span style="font-size:13px;font-weight:500;color:#5B6460">({{ $wizardState['total_completed'] }} of {{ $wizardState['total_steps'] }} total)</span>
                    </div>
                </div>
                <span class="ph-badge {{ $wizardState['is_ready'] ? 'ph-badge-success' : 'ph-badge-warning' }}">
                    {{ $wizardState['is_ready'] ? 'Store Ready' : 'Setup In Progress' }}
                </span>
            </div>
            <div style="height:10px;border-radius:99px;background:#E3E7E4;overflow:hidden">
                <div style="height:100%;width:{{ $wizardState['progress_percent'] }}%;background:#17603F;transition:width .25s"></div>
            </div>
        </section>

        {{-- 6-Step Checklist --}}
        <section style="display:flex;flex-direction:column;gap:12px" aria-label="Setup steps">
            @foreach($wizardState['steps'] as $index => $step)
                <article class="card" style="padding:20px 24px;display:flex;align-items:center;gap:18px;flex-wrap:wrap">
                    <div style="width:36px;height:36px;border-radius:50%;flex:none;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:14px;{{ $step['completed'] ? 'background:#17603F;color:#fff' : 'background:#EEF1EF;color:#3B4540;border:2px solid #C4CCC7' }}">
                        @if($step['completed'])
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg>
                        @else
                            {{ $index + 1 }}
                        @endif
                    </div>

                    <div style="flex:1;min-width:240px">
                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                            <h2 style="margin:0;font-size:16px;font-weight:700;color:#101814">{{ $step['title'] }}</h2>
                            @if($step['optional'])
                                <span class="ph-badge ph-badge-neutral">Optional</span>
                            @endif
                            <span class="ph-badge {{ $step['completed'] ? 'ph-badge-success' : ($step['optional'] ? 'ph-badge-info' : 'ph-badge-warning') }}">
                                {{ $step['completed'] ? 'Complete' : ($step['optional'] ? 'Optional' : 'Action Needed') }}
                            </span>
                        </div>
                        <p style="margin:4px 0 0;font-size:13.5px;color:#46504A;line-height:1.5">{{ $step['why'] }}</p>
                        <div style="margin-top:6px;font-size:12.5px;font-weight:600;color:#5B6460">{{ $step['detail'] }}</div>
                    </div>

                    <a href="{{ $step['action_url'] }}" class="ph-btn {{ $step['completed'] ? 'ph-btn-secondary' : 'ph-btn-primary' }} ph-btn-sm">
                        {{ $step['action_label'] }} &rarr;
                    </a>
                </article>
            @endforeach
        </section>
    </main>
</x-layouts::admin>
