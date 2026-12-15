{{-- Compact Admin Global Search Modal (Ctrl+K) --}}
<div
    id="ph-global-search-modal"
    hidden
    role="dialog"
    aria-modal="true"
    aria-labelledby="ph-gs-label"
    class="fixed inset-0 z-[80] flex items-start justify-center p-3 sm:p-6 pt-12 sm:pt-20"
    style="background:rgba(15,42,32,.48);backdrop-filter:blur(2px)"
>
    <div
        id="ph-gs-panel"
        class="w-full max-w-[560px] bg-white rounded-xl border border-[#D3D9D5] shadow-2xl overflow-hidden"
        style="max-height:min(78vh,540px);display:flex;flex-direction:column"
    >
        <div class="flex items-center gap-2.5 px-3.5 py-2.5 border-b border-[#E3E7E4]">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="#5B6460" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="shrink-0">
                <circle cx="11" cy="11" r="7"/>
                <path d="m20 20-3.5-3.5"/>
            </svg>
            <label id="ph-gs-label" for="ph-gs-input" class="sr-only">Global admin search</label>
            <input
                id="ph-gs-input"
                type="search"
                autocomplete="off"
                spellcheck="false"
                maxlength="80"
                placeholder="Search orders, products, customers, listings..."
                role="combobox"
                aria-autocomplete="list"
                aria-expanded="false"
                aria-controls="ph-gs-results"
                aria-activedescendant=""
                class="w-full min-h-[38px] bg-transparent border-0 text-sm text-[#101814] placeholder-[#6B7570] focus:outline-none"
            >
            <button
                type="button"
                id="ph-gs-close"
                aria-label="Close global search"
                class="shrink-0 inline-flex items-center justify-center min-h-[32px] px-2 rounded-md border border-[#D3D9D5] bg-[#F4F6F5] text-[11px] font-semibold text-[#46504A] hover:bg-[#E7ECE9] cursor-pointer"
            >
                Esc
            </button>
        </div>

        <div
            id="ph-gs-results"
            role="listbox"
            aria-label="Search results"
            class="overflow-y-auto p-2"
            style="flex:1;min-height:110px"
        >
            <div class="px-3 py-6 text-center text-xs text-[#5B6460]">
                Type at least 2 characters to search authorized records.
            </div>
        </div>

        <div class="flex items-center justify-between px-3.5 py-2 border-t border-[#EEF1EF] bg-[#FAFBFA] text-[11px] text-[#5B6460]">
            <span>↑↓ Navigate · Enter Open · Esc Close</span>
            <span>Role-scoped results</span>
        </div>
    </div>
</div>

<style>
    .ph-gs-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 9px 12px;
        border-radius: 8px;
        text-decoration: none !important;
        color: #101814;
        cursor: pointer;
        border: 1px solid transparent;
    }
    .ph-gs-item:hover,
    .ph-gs-item.is-active {
        background: #EEF5F0;
        border-color: #C7DFCF;
    }
    .ph-gs-item-title {
        font-size: 13.5px;
        font-weight: 600;
        color: #101814;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .ph-gs-item-sub {
        font-size: 12px;
        color: #5B6460;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        margin-top: 1px;
    }
</style>

<script>
    (function () {
        var modal = document.getElementById('ph-global-search-modal');
        var panel = document.getElementById('ph-gs-panel');
        var input = document.getElementById('ph-gs-input');
        var resultsEl = document.getElementById('ph-gs-results');
        var closeBtn = document.getElementById('ph-gs-close');
        var searchUrl = @json(route('admin.search'));

        if (!modal || !panel || !input || !resultsEl) return;

        var debounceTimer = null;
        var abortController = null;
        var lastTrigger = null;
        var activeIndex = -1;
        var currentItems = [];

        function escapeHtml(str) {
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function setEmptyState() {
            currentItems = [];
            activeIndex = -1;
            input.setAttribute('aria-expanded', 'false');
            input.setAttribute('aria-activedescendant', '');
            resultsEl.innerHTML = '<div class="px-3 py-6 text-center text-xs text-[#5B6460]">Type at least 2 characters to search authorized records.</div>';
        }

        function setLoadingState() {
            currentItems = [];
            activeIndex = -1;
            input.setAttribute('aria-expanded', 'false');
            input.setAttribute('aria-activedescendant', '');
            resultsEl.innerHTML = '<div class="px-3 py-6 text-center text-xs text-[#5B6460]" role="status">Searching…</div>';
        }

        function setNoResultsState(query) {
            currentItems = [];
            activeIndex = -1;
            input.setAttribute('aria-expanded', 'false');
            input.setAttribute('aria-activedescendant', '');
            resultsEl.innerHTML = '<div class="px-3 py-6 text-center text-xs text-[#5B6460]">No matching records found for “' + escapeHtml(query) + '”.</div>';
        }

        function setErrorState() {
            currentItems = [];
            activeIndex = -1;
            input.setAttribute('aria-expanded', 'false');
            input.setAttribute('aria-activedescendant', '');
            resultsEl.innerHTML = '<div class="px-3 py-6 text-center text-xs text-[#B42318]" role="alert">Unable to complete search right now. Please try again.</div>';
        }

        function updateActiveItem(nextIndex) {
            if (!currentItems.length) {
                activeIndex = -1;
                input.setAttribute('aria-activedescendant', '');
                return;
            }
            if (nextIndex < 0) nextIndex = currentItems.length - 1;
            if (nextIndex >= currentItems.length) nextIndex = 0;

            currentItems.forEach(function (el, idx) {
                var selected = idx === nextIndex;
                el.classList.toggle('is-active', selected);
                el.setAttribute('aria-selected', String(selected));
                if (selected) {
                    input.setAttribute('aria-activedescendant', el.id);
                    el.scrollIntoView({ block: 'nearest' });
                }
            });
            activeIndex = nextIndex;
        }

        function renderGroups(data) {
            var groups = Array.isArray(data && data.groups) ? data.groups : [];
            if (!groups.length) {
                setNoResultsState(data && data.query ? data.query : input.value.trim());
                return;
            }

            var html = '';
            var itemCounter = 0;
            groups.forEach(function (group) {
                var items = Array.isArray(group.items) ? group.items : [];
                if (!items.length) return;
                html += '<div class="mb-2 last:mb-0">';
                html += '<div class="px-3 py-1 text-[10.5px] font-semibold uppercase tracking-wider text-[#5B6460]">' + escapeHtml(group.label) + '</div>';
                items.forEach(function (item) {
                    var itemId = 'ph-gs-opt-' + itemCounter++;
                    html += '<a id="' + itemId + '" role="option" aria-selected="false" href="' + escapeHtml(item.url) + '" class="ph-gs-item">';
                    html += '<div class="min-w-0 flex-1">';
                    html += '<div class="ph-gs-item-title">' + escapeHtml(item.title) + '</div>';
                    html += '<div class="ph-gs-item-sub">' + escapeHtml(item.subtitle) + '</div>';
                    html += '</div>';
                    html += '<span class="text-[11px] font-semibold text-[#17603F] shrink-0">Open →</span>';
                    html += '</a>';
                });
                html += '</div>';
            });

            resultsEl.innerHTML = html;
            currentItems = Array.prototype.slice.call(resultsEl.querySelectorAll('.ph-gs-item'));
            input.setAttribute('aria-expanded', currentItems.length ? 'true' : 'false');
            updateActiveItem(0);
        }

        function performSearch(query) {
            if (abortController) {
                abortController.abort();
            }
            if (query.length < 2) {
                setEmptyState();
                return;
            }

            setLoadingState();
            abortController = new AbortController();

            fetch(searchUrl + '?q=' + encodeURIComponent(query), {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin',
                signal: abortController.signal
            })
                .then(function (res) {
                    if (!res.ok) {
                        throw new Error('HTTP ' + res.status);
                    }
                    return res.json();
                })
                .then(function (data) {
                    renderGroups(data);
                })
                .catch(function (err) {
                    if (err && err.name === 'AbortError') return;
                    setErrorState();
                });
        }

        function openModal(trigger) {
            lastTrigger = trigger || document.activeElement;
            modal.hidden = false;
            input.focus();
            if (input.value.trim().length >= 2) {
                performSearch(input.value.trim());
            } else {
                setEmptyState();
            }
        }

        function closeModal() {
            if (modal.hidden) return;
            modal.hidden = true;
            if (debounceTimer) clearTimeout(debounceTimer);
            if (abortController) abortController.abort();
            if (lastTrigger && typeof lastTrigger.focus === 'function') {
                lastTrigger.focus();
            }
        }

        document.addEventListener('click', function (e) {
            var trigger = e.target.closest('[data-global-search-open]');
            if (trigger) {
                e.preventDefault();
                openModal(trigger);
                return;
            }
            if (!modal.hidden && e.target === modal) {
                closeModal();
            }
        });

        if (closeBtn) {
            closeBtn.addEventListener('click', function () {
                closeModal();
            });
        }

        input.addEventListener('input', function () {
            var query = input.value.trim();
            if (debounceTimer) clearTimeout(debounceTimer);
            if (query.length < 2) {
                if (abortController) abortController.abort();
                setEmptyState();
                return;
            }
            debounceTimer = setTimeout(function () {
                performSearch(query);
            }, 250);
        });

        input.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                updateActiveItem(activeIndex + 1);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                updateActiveItem(activeIndex - 1);
            } else if (e.key === 'Enter') {
                if (activeIndex >= 0 && currentItems[activeIndex]) {
                    e.preventDefault();
                    window.location.assign(currentItems[activeIndex].href);
                }
            } else if (e.key === 'Escape') {
                e.preventDefault();
                closeModal();
            }
        });

        document.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                if (modal.hidden) {
                    openModal(document.activeElement);
                } else {
                    closeModal();
                }
                return;
            }
            if (e.key === 'Escape' && !modal.hidden) {
                e.preventDefault();
                closeModal();
            }
        });
    })();
</script>
