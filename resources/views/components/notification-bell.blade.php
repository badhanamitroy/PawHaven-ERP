@props([
    'variant' => 'light',
    'align' => 'right',
])

@php
    $bellUser = auth()->user();
    $initialUnread = 0;
    if ($bellUser instanceof \App\Models\User && \Illuminate\Support\Facades\Schema::hasTable('in_app_notifications')) {
        $initialUnread = \App\Models\InAppNotification::query()
            ->visibleTo($bellUser)
            ->whereNull('read_at')
            ->count();
    }
    $badgeText = $initialUnread > 99 ? '99+' : (string) $initialUnread;
    $uid = 'ph-notif-'.\Illuminate\Support\Str::random(6);
    $isDark = $variant === 'dark';
@endphp

<div class="relative inline-flex" data-ph-notif-root id="{{ $uid }}">
    <button
        type="button"
        data-ph-notif-toggle
        aria-label="Notifications"
        aria-expanded="false"
        aria-controls="{{ $uid }}-panel"
        class="{{ $isDark
            ? 'relative inline-flex items-center justify-center w-9 h-9 rounded-lg text-[#D5E3DB] hover:text-white hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-[#4ADE80] cursor-pointer'
            : 'relative inline-flex items-center justify-center w-9 h-9 rounded-full border border-[#e2ece6] bg-white text-[#1b4332] hover:bg-[#effaf2] focus-visible:outline-2 focus-visible:outline-[#17603F] cursor-pointer' }}"
    >
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/>
            <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
        </svg>
        <span
            data-ph-notif-badge
            @if($initialUnread <= 0) hidden @endif
            style="position:absolute;top:-3px;right:-3px;min-width:17px;height:17px;padding:0 4px;border-radius:999px;background:#DC2626;color:#fff;font-size:10px;font-weight:700;line-height:17px;text-align:center;box-shadow:0 0 0 2px {{ $isDark ? '#0F2A20' : '#fff' }}"
        >{{ $badgeText }}</span>
    </button>

    <div
        id="{{ $uid }}-panel"
        data-ph-notif-panel
        hidden
        role="region"
        aria-label="Recent notifications"
        class="{{ $align === 'sidebar' ? 'ph-notif-panel-sidebar' : '' }}"
        style="position:absolute;top:calc(100% + 8px);{{ $align === 'left' ? 'left:0;' : ($align === 'sidebar' ? '' : 'right:0;') }}width:min(340px,calc(100vw - 24px));z-index:85;background:#fff;color:#1B2420;border:1px solid #D3D9D5;border-radius:12px;box-shadow:0 16px 40px rgba(16,24,20,.18);overflow:hidden"
    >
        <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 14px;border-bottom:1px solid #E3E7E4;background:#FAFBFA">
            <span style="font-size:13px;font-weight:700;color:#101814">Notifications</span>
            <button
                type="button"
                data-ph-notif-read-all
                style="border:0;background:transparent;color:#17603F;font:inherit;font-size:12px;font-weight:600;cursor:pointer;padding:2px 6px;border-radius:6px"
            >
                Mark all as read
            </button>
        </div>

        <div data-ph-notif-list style="max-height:320px;overflow-y:auto">
            <div style="padding:20px 14px;text-align:center;font-size:12.5px;color:#5B6460">Loading notifications…</div>
        </div>

        <div style="padding:9px 14px;border-top:1px solid #EEF1EF;background:#FAFBFA;text-align:center">
            <a href="{{ auth()->user()?->isCustomer() ? route('dashboard').'#notifications' : route('notifications.index') }}" style="font-size:12.5px;font-weight:600;color:#17603F;text-decoration:none">
                View all notifications →
            </a>
        </div>
    </div>
</div>

@once
<style>
    .ph-notif-panel-sidebar { left: 0; right: auto; }
    @media (max-width: 1023px) {
        .ph-notif-panel-sidebar { left: auto; right: 0; }
    }
</style>
<script>
    (function () {
        var feedUrl = @json(route('notifications.feed'));
        var readAllUrl = @json(route('notifications.read-all'));
        var csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        function esc(str) {
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function updateAllBadges(count) {
            var text = count > 99 ? '99+' : String(count);
            document.querySelectorAll('[data-ph-notif-badge]').forEach(function (badge) {
                badge.textContent = text;
                badge.hidden = count <= 0;
            });
        }

        function closeAllPanels(restoreFocusForRoot) {
            document.querySelectorAll('[data-ph-notif-root]').forEach(function (root) {
                var panel = root.querySelector('[data-ph-notif-panel]');
                var btn = root.querySelector('[data-ph-notif-toggle]');
                if (panel && !panel.hidden) {
                    panel.hidden = true;
                    if (btn) {
                        btn.setAttribute('aria-expanded', 'false');
                        if (restoreFocusForRoot === root) btn.focus();
                    }
                }
            });
        }

        function renderList(listEl, data) {
            var items = Array.isArray(data && data.items) ? data.items : [];
            updateAllBadges(Number(data && data.unread_count ? data.unread_count : 0));

            if (!items.length) {
                listEl.innerHTML = '<div style="padding:24px 14px;text-align:center;font-size:12.5px;color:#5B6460">You\'re all caught up. No notifications yet.</div>';
                return;
            }

            var html = '';
            items.forEach(function (item) {
                var bg = item.is_read ? '#fff' : '#F3FAF5';
                html += '<div style="padding:10px 14px;border-bottom:1px solid #EEF1EF;background:' + bg + ';display:flex;gap:10px;align-items:flex-start">';
                if (!item.is_read) {
                    html += '<span aria-hidden="true" style="width:7px;height:7px;border-radius:50%;background:#17603F;margin-top:6px;flex:none"></span>';
                } else {
                    html += '<span aria-hidden="true" style="width:7px;height:7px;flex:none"></span>';
                }
                html += '<div style="flex:1;min-width:0">';
                html += '<a href="' + esc(item.open_url) + '" style="display:block;font-size:13px;font-weight:600;color:#101814;text-decoration:none;line-height:1.35">' + esc(item.title) + '</a>';
                html += '<div style="font-size:12px;color:#5B6460;margin-top:2px;line-height:1.4">' + esc(item.body) + '</div>';
                html += '<div style="display:flex;align-items:center;justify-content:space-between;margin-top:5px;font-size:11px;color:#6B7570">';
                html += '<span>' + esc(item.created_at_human) + '</span>';
                if (!item.is_read) {
                    html += '<button type="button" data-ph-notif-mark-read="' + esc(item.read_url) + '" style="border:0;background:transparent;color:#17603F;font:inherit;font-size:11px;font-weight:600;cursor:pointer;padding:0">Mark read</button>';
                }
                html += '</div></div></div>';
            });
            listEl.innerHTML = html;
        }

        function loadFeed(root) {
            var listEl = root.querySelector('[data-ph-notif-list]');
            if (!listEl) return;
            listEl.innerHTML = '<div style="padding:20px 14px;text-align:center;font-size:12.5px;color:#5B6460" role="status">Loading notifications…</div>';

            fetch(feedUrl, {
                method: 'GET',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            })
                .then(function (r) {
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    return r.json();
                })
                .then(function (data) {
                    renderList(listEl, data);
                })
                .catch(function () {
                    listEl.innerHTML = '<div style="padding:20px 14px;text-align:center;font-size:12.5px;color:#B42318" role="alert">Unable to load notifications.</div>';
                });
        }

        document.addEventListener('click', function (e) {
            var toggle = e.target.closest('[data-ph-notif-toggle]');
            if (toggle) {
                e.preventDefault();
                var root = toggle.closest('[data-ph-notif-root]');
                var panel = root?.querySelector('[data-ph-notif-panel]');
                if (!root || !panel) return;
                var willOpen = panel.hidden;
                closeAllPanels(null);
                if (willOpen) {
                    panel.hidden = false;
                    toggle.setAttribute('aria-expanded', 'true');
                    loadFeed(root);
                }
                return;
            }

            var markReadBtn = e.target.closest('[data-ph-notif-mark-read]');
            if (markReadBtn) {
                e.preventDefault();
                var url = markReadBtn.getAttribute('data-ph-notif-mark-read');
                var root = markReadBtn.closest('[data-ph-notif-root]');
                fetch(url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    credentials: 'same-origin'
                }).then(function () {
                    if (root) loadFeed(root);
                });
                return;
            }

            var readAllBtn = e.target.closest('[data-ph-notif-read-all]');
            if (readAllBtn) {
                e.preventDefault();
                var root = readAllBtn.closest('[data-ph-notif-root]');
                fetch(readAllUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    credentials: 'same-origin'
                }).then(function () {
                    if (root) loadFeed(root);
                });
                return;
            }

            if (!e.target.closest('[data-ph-notif-root]')) {
                closeAllPanels(null);
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                var openPanel = document.querySelector('[data-ph-notif-panel]:not([hidden])');
                if (openPanel) {
                    closeAllPanels(openPanel.closest('[data-ph-notif-root]'));
                }
            }
        });
    })();
</script>
@endonce
