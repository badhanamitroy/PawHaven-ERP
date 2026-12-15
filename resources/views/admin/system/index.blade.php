<x-layouts::admin title="System & Security Health" breadcrumbs="System Health">
@php
    $issues = [];
    if (! $checks['database']['connected']) {
        $issues[] = [
            'text' => 'Database connection is unavailable'.($checks['database']['error'] ? ': '.$checks['database']['error'] : '.'),
            'code' => null,
        ];
    } elseif (! $checks['database']['schema_ready']) {
        $issues[] = [
            'text' => 'Database schema or migration history needs review (state: '.str_replace('_', ' ', $checks['database']['migration_state']).'). Inspect migration status without mutating live data:',
            'code' => 'php artisan migrate:status',
        ];
    }
    if (! $checks['storage']['linked']) {
        $issues[] = [
            'text' => 'Public storage symlink is missing, so uploaded images may not load. Link public storage with:',
            'code' => 'php artisan storage:link',
        ];
    }
    if (! $checks['storage']['writable']) {
        $issues[] = [
            'text' => 'Storage directory is read-only. Ensure the application process has write permissions to the public storage disk.',
            'code' => null,
        ];
    }
    if (! $checks['mail']['from_address_configured']) {
        $issues[] = [
            'text' => 'Mail sender address is not configured. Outgoing notifications and verification emails require a configured sender address.',
            'code' => null,
        ];
    }
    if ($checks['app']['debug']) {
        $issues[] = [
            'text' => 'Debug mode is enabled. This is acceptable for local development, but disable it before deploying to production.',
            'code' => null,
        ];
    }
@endphp

<main class="ph-main">
    <style>
        .sys-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; }
        @media(max-width:1200px) { .sys-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media(max-width:760px) { .sys-grid { grid-template-columns: 1fr; } }
        .sys-hc { padding: 20px 22px; }
        .sys-hh { display: flex; align-items: center; gap: 10px; margin-bottom: 12px; }
        .sys-hh h2 { margin: 0; font-size: 12px; letter-spacing: .08em; text-transform: uppercase; color: #46504A; font-weight: 700; flex: 1; }
        .sys-dl { margin: 0; }
        .sys-kv { display: flex; justify-content: space-between; align-items: center; gap: 16px; padding: 9px 0; border-bottom: 1px solid #EEF1EF; font-size: 13.5px; }
        .sys-kv:last-child { border-bottom: 0; }
        .sys-kv dt { color: #5B6460; }
        .sys-kv dd { margin: 0; font-weight: 600; text-align: right; color: #101814; word-break: break-word; }
        .sys-hn { font-size: 12.5px; color: #5B6460; margin: 10px 0 0; line-height: 1.5; }
        .sys-alert { display: flex; gap: 12px; padding: 16px 18px; border-radius: 10px; background: #FFF8EC; border: 1px solid #F3D9A8; color: #6B3D05; }
        .sys-alert ul { margin: 6px 0 0; padding-left: 18px; font-size: 13.5px; line-height: 1.6; }
        .sys-alert code, .sys-nt code { font-family: ui-monospace, Menlo, monospace; background: rgba(0,0,0,.06); padding: 1px 6px; border-radius: 4px; font-size: 12.5px; }
        .sys-nts { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        @media(max-width:900px) { .sys-nts { grid-template-columns: 1fr; } }
        .sys-nt { display: flex; gap: 14px; padding: 16px; border: 1px solid #E3E7E4; border-radius: 10px; background: #FAFBFA; }
        .sys-nt-n { width: 28px; height: 28px; border-radius: 50%; background: #E3F3E9; color: #14573A; font-weight: 700; font-size: 13px; display: flex; align-items: center; justify-content: center; flex: none; }
        .sys-nt h3 { margin: 0 0 2px; font-size: 14px; font-weight: 700; color: #101814; }
        .sys-nt p { margin: 0; font-size: 13.5px; line-height: 1.55; color: #46504A; }
    </style>

    {{-- Header --}}
    <header class="ph-header">
        <div class="ph-header-title">
            <div class="ph-crumb">Platform / System &amp; Security Health</div>
            <h1 class="ph-h1">System &amp; Security Health</h1>
            <div class="ph-sub">Inspect self-hosted environment connectivity, storage links, authentication status and production readiness.</div>
        </div>
        <span class="ph-badge ph-badge-success" style="padding:6px 12px">Self-hosted &amp; independent</span>
        <button type="button" id="sys-copy-summary" class="ph-btn ph-btn-secondary">Copy summary</button>
    </header>

    {{-- Diagnostic Issues Alert (only rendered for actual backend warnings/failures) --}}
    @if(count($issues) > 0)
        <div class="sys-alert" role="status">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex:none;margin-top:1px">
                <path d="M12 3 2 20h20zM12 10v4M12 17h.01"/>
            </svg>
            <div>
                <strong>{{ count($issues) }} {{ count($issues) === 1 ? 'item needs attention' : 'items need attention' }}</strong>
                <ul>
                    @foreach($issues as $issue)
                        <li>
                            {{ $issue['text'] }}
                            @if($issue['code'])
                                <code>{{ $issue['code'] }}</code>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    {{-- 6-Card Diagnostic Grid --}}
    <section class="sys-grid" id="sys-health-cards" aria-label="System checks">
        {{-- 1. Application Stack --}}
        <article class="card sys-hc" data-health-card>
            <div class="sys-hh">
                <h2>Application Stack</h2>
                <span class="ph-badge ph-badge-neutral">Laravel {{ $checks['app']['laravel_version'] }}</span>
            </div>
            <dl class="sys-dl">
                <div class="sys-kv">
                    <dt>PHP version</dt>
                    <dd>{{ $checks['app']['php_version'] }}</dd>
                </div>
                <div class="sys-kv">
                    <dt>Environment</dt>
                    <dd style="text-transform:capitalize">{{ $checks['app']['env'] }}</dd>
                </div>
                <div class="sys-kv">
                    <dt>Debug mode</dt>
                    <dd>
                        @if($checks['app']['debug'])
                            <span class="ph-badge ph-badge-warning">Enabled (local dev)</span>
                        @else
                            <span class="ph-badge ph-badge-success">Disabled (recommended)</span>
                        @endif
                    </dd>
                </div>
                <div class="sys-kv">
                    <dt>App timezone</dt>
                    <dd>{{ $checks['app']['timezone'] }}</dd>
                </div>
                <div class="sys-kv">
                    <dt>App locale</dt>
                    <dd>{{ strtoupper($checks['app']['locale']) }}</dd>
                </div>
            </dl>
        </article>

        {{-- 2. Database Engine --}}
        <article class="card sys-hc" data-health-card>
            <div class="sys-hh">
                <h2>Database Engine</h2>
                @if($checks['database']['connected'] && $checks['database']['schema_ready'])
                    <span class="ph-badge ph-badge-success">Connected</span>
                @elseif($checks['database']['connected'])
                    <span class="ph-badge ph-badge-warning">Schema review</span>
                @else
                    <span class="ph-badge ph-badge-danger">Disconnected</span>
                @endif
            </div>
            <dl class="sys-dl">
                <div class="sys-kv">
                    <dt>Driver</dt>
                    <dd>{{ strtoupper($checks['database']['driver']) }}</dd>
                </div>
                <div class="sys-kv">
                    <dt>Schema tables</dt>
                    <dd>{{ $checks['database']['tables'] }} tables active</dd>
                </div>
                <div class="sys-kv">
                    <dt>Application Schema</dt>
                    <dd>
                        <span class="ph-badge {{ $checks['database']['schema_ready'] ? 'ph-badge-success' : 'ph-badge-warning' }}">
                            {{ $checks['database']['schema_ready'] ? 'Current' : 'Review required' }}
                        </span>
                    </dd>
                </div>
                <div class="sys-kv">
                    <dt>Migration History</dt>
                    <dd>{{ str_replace('_', ' ', ucfirst($checks['database']['migration_state'])) }}</dd>
                </div>
                @if($checks['database']['pending_migrations'] > 0)
                    <div class="sys-kv">
                        <dt>Pending migrations</dt>
                        <dd><span class="ph-badge ph-badge-warning">{{ $checks['database']['pending_migrations'] }}</span></dd>
                    </div>
                @endif
                @if($checks['database']['unknown_applied_migrations'] > 0)
                    <div class="sys-kv">
                        <dt>Unknown applied migrations</dt>
                        <dd><span class="ph-badge ph-badge-warning">{{ $checks['database']['unknown_applied_migrations'] }}</span></dd>
                    </div>
                @endif
            </dl>

            @if($checks['database']['missing_tables'] !== [] || $checks['database']['missing_columns'] !== [])
                <div style="margin-top:10px;padding:10px 12px;border-radius:8px;background:#FFF8EC;color:#6B3D05;font-size:12px">
                    @if($checks['database']['missing_tables'] !== [])
                        <div>Missing tables: {{ implode(', ', $checks['database']['missing_tables']) }}</div>
                    @endif
                    @if($checks['database']['missing_columns'] !== [])
                        <div>Missing columns: {{ implode(', ', $checks['database']['missing_columns']) }}</div>
                    @endif
                </div>
            @endif

            @if(! $checks['database']['schema_ready'])
                <p class="sys-hn">Confirm the active database and verify a backup before running migrations. This view never alters the schema.</p>
            @endif
            @if($checks['database']['error'])
                <p class="sys-hn" style="color:#9B1C12">{{ $checks['database']['error'] }}</p>
            @endif
        </article>

        {{-- 3. Media Storage --}}
        <article class="card sys-hc" data-health-card>
            <div class="sys-hh">
                <h2>Media Storage</h2>
                @if($checks['storage']['linked'])
                    <span class="ph-badge ph-badge-success">Symlink active</span>
                @else
                    <span class="ph-badge ph-badge-danger">Symlink missing</span>
                @endif
            </div>
            <dl class="sys-dl">
                <div class="sys-kv">
                    <dt>Filesystem disk</dt>
                    <dd>{{ strtoupper($checks['storage']['disk']) }}</dd>
                </div>
                <div class="sys-kv">
                    <dt>Directory writable</dt>
                    <dd>
                        <span class="ph-badge {{ $checks['storage']['writable'] ? 'ph-badge-success' : 'ph-badge-danger' }}">
                            {{ $checks['storage']['writable'] ? 'Yes' : 'Read-only' }}
                        </span>
                    </dd>
                </div>
                <div class="sys-kv">
                    <dt>Public assets</dt>
                    <dd>/storage &rarr; storage/app/public</dd>
                </div>
            </dl>
        </article>

        {{-- 4. Security & Auth --}}
        <article class="card sys-hc" data-health-card>
            <div class="sys-hh">
                <h2>Security &amp; Auth</h2>
                <span class="ph-badge ph-badge-neutral">Fortify 2FA</span>
            </div>
            <dl class="sys-dl">
                <div class="sys-kv">
                    <dt>Admin 2FA</dt>
                    <dd>{{ $checks['security']['admin_2fa_enforced'] ? 'Enforced (Email OTP)' : 'Optional' }}</dd>
                </div>
                <div class="sys-kv">
                    <dt>Session driver</dt>
                    <dd>{{ strtoupper($checks['security']['session_driver']) }}</dd>
                </div>
                <div class="sys-kv">
                    <dt>Session lifetime</dt>
                    <dd>{{ $checks['security']['session_lifetime'] }} minutes</dd>
                </div>
                <div class="sys-kv">
                    <dt>HTTPS in production</dt>
                    <dd>{{ $checks['security']['https_recommended'] ? 'Recommended' : 'Local HTTP allowed' }}</dd>
                </div>
            </dl>
        </article>

        {{-- 5. Mail Services --}}
        <article class="card sys-hc" data-health-card>
            <div class="sys-hh">
                <h2>Mail Services</h2>
                <span class="ph-badge ph-badge-info">{{ strtoupper($checks['mail']['mailer']) }}</span>
            </div>
            <dl class="sys-dl">
                <div class="sys-kv">
                    <dt>SMTP status</dt>
                    <dd>{{ $checks['mail']['host'] }}</dd>
                </div>
                <div class="sys-kv">
                    <dt>Sender address</dt>
                    <dd>
                        <span class="ph-badge {{ $checks['mail']['from_address_configured'] ? 'ph-badge-success' : 'ph-badge-warning' }}">
                            {{ $checks['mail']['from_address_configured'] ? 'Configured' : 'Missing' }}
                        </span>
                    </dd>
                </div>
            </dl>
            <p class="sys-hn">Passwords and SMTP keys are never exposed in administrative views.</p>
        </article>

        {{-- 6. Cache & Queues --}}
        <article class="card sys-hc" data-health-card>
            <div class="sys-hh">
                <h2>Cache &amp; Queues</h2>
                <span class="ph-badge ph-badge-success">Self-hosted</span>
            </div>
            <dl class="sys-dl">
                <div class="sys-kv">
                    <dt>Cache driver</dt>
                    <dd>{{ strtoupper($checks['cache_queue']['cache_driver']) }}</dd>
                </div>
                <div class="sys-kv">
                    <dt>Queue driver</dt>
                    <dd>{{ strtoupper($checks['cache_queue']['queue_driver']) }}</dd>
                </div>
                <div class="sys-kv">
                    <dt>Remote license check</dt>
                    <dd>None (100% free / unlocked)</dd>
                </div>
            </dl>
        </article>
    </section>

    {{-- Operational Readiness Notes --}}
    <section class="card" style="padding:24px">
        <h2 style="margin:0;font-size:16px;font-weight:700;color:#101814">Operational Readiness Notes</h2>
        <p style="margin:2px 0 18px;font-size:13px;color:#5B6460">Review before going live.</p>

        <div class="sys-nts">
            <div class="sys-nt">
                <span class="sys-nt-n">1</span>
                <div>
                    <h3>Production configuration</h3>
                    <p>Before launch, review debug mode, HTTPS, secure session cookies, mail delivery and private storage permissions.</p>
                </div>
            </div>
            <div class="sys-nt">
                <span class="sys-nt-n">2</span>
                <div>
                    <h3>First shop owner</h3>
                    <p>The Platform Administrator and Shop Owner are separate. Use Business Management to assign the first verified owner after installation.</p>
                </div>
            </div>
            <div class="sys-nt">
                <span class="sys-nt-n">3</span>
                <div>
                    <h3>Safe schema upgrades</h3>
                    <p>Check migration status and create a verified backup before an upgrade. Never use reset, refresh or fresh migrations on live data.</p>
                </div>
            </div>
            <div class="sys-nt">
                <span class="sys-nt-n">4</span>
                <div>
                    <h3>Release validation</h3>
                    <p>This page does not run tests. Execute the documented validation suite on the release and target database before deploying.</p>
                </div>
            </div>
        </div>
    </section>
</main>

<script>
    (function () {
        var btn = document.getElementById('sys-copy-summary');
        if (!btn) return;
        btn.addEventListener('click', function () {
            var lines = ['PawHaven System & Security Health'];
            document.querySelectorAll('[data-health-card]').forEach(function (card) {
                var title = card.querySelector('.sys-hh h2');
                var badge = card.querySelector('.sys-hh .ph-badge');
                if (title) {
                    lines.push(title.textContent.trim() + (badge ? ' (' + badge.textContent.trim() + ')' : ''));
                }
                card.querySelectorAll('.sys-kv').forEach(function (kv) {
                    var dt = kv.querySelector('dt');
                    var dd = kv.querySelector('dd');
                    if (dt && dd) {
                        lines.push('  ' + dt.textContent.trim() + ': ' + dd.textContent.trim());
                    }
                });
            });
            var text = lines.join('\n');
            var onDone = function () {
                btn.textContent = 'Summary copied';
                setTimeout(function () { btn.textContent = 'Copy summary'; }, 1800);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(onDone, function () { btn.textContent = 'Copy unavailable'; });
            } else {
                btn.textContent = 'Copy unavailable';
            }
        });
    })();
</script>
</x-layouts::admin>
