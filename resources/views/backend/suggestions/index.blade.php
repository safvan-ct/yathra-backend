@extends('layouts.backend')

@section('title', 'Suggestion Hub')

@section('content')
    @php
        $statusTabs = [
            'Pending' => 'ti-clock',
            'Approved' => 'ti-circle-check',
            'Rejected' => 'ti-x',
            'Flagged' => 'ti-flag',
        ];
        $pending = (int) ($pendingSuggestions ?? 0);
    @endphp

    <x-admin.page-head icon="message-2" title="Suggestion Hub"
        subtitle="Data sent in by app users. Open one, check it, then approve, reject or flag it.">
        <span id="sgPendingPill" class="y-pill {{ $pending > 0 ? 'y-tone-warn' : 'y-tone-good' }}">
            <i class="ti {{ $pending > 0 ? 'ti-clock' : 'ti-circle-check' }}"></i>
            <span>{{ $pending > 0 ? number_format($pending) . ' waiting for review' : 'Nothing waiting' }}</span>
        </span>
        <button type="button" class="btn btn-light" data-bs-toggle="modal" data-bs-target="#sgKeysModal"
            title="Keyboard shortcuts (?)">
            <i class="ti ti-keyboard me-1"></i>Shortcuts
        </button>
    </x-admin.page-head>

    <div class="y-sg" id="sg">
        {{-- Queue --}}
        <div class="card y-sg-queue">
            <div class="y-sg-queue-head">
                <div class="y-sg-tabs" role="tablist" aria-label="Status">
                    @foreach ($statusTabs as $status => $icon)
                        <button type="button" class="y-sg-tab" role="tab" data-status="{{ $status }}"
                            aria-selected="false">
                            <i class="ti {{ $icon }}" aria-hidden="true"></i>
                            <span>{{ $status }}</span>
                            <b data-count="{{ $status }}">–</b>
                        </button>
                    @endforeach
                </div>

                <div class="y-sg-search">
                    <i class="ti ti-search" aria-hidden="true"></i>
                    <input type="search" class="form-control form-control-sm" id="sgSearch" maxlength="100"
                        placeholder="Name, phone, bus, stop or #id" aria-label="Search suggestions" autocomplete="off">
                </div>

                <div class="y-sg-filters">
                    <select class="form-select form-select-sm" id="sgType" aria-label="Type">
                        <option value="">All types</option>
                        <option value="Bus">Bus</option>
                        <option value="Stop">Stop</option>
                        <option value="Route">Route</option>
                        <option value="Trip">Trip</option>
                        <option value="Route Stop">Route stop</option>
                    </select>
                    <select class="form-select form-select-sm" id="sgSort" aria-label="Order">
                        <option value="">Default order</option>
                        <option value="oldest">Oldest first</option>
                        <option value="newest">Newest first</option>
                    </select>
                </div>

                <div class="y-sg-summary">
                    <span id="sgSummary" aria-live="polite">Loading…</span>
                    <button type="button" class="btn btn-sm btn-link p-0 text-decoration-none" id="sgSelectToggle">
                        <i class="ti ti-checkbox me-1"></i>Select
                    </button>
                </div>
            </div>

            <div class="y-sg-list" id="sgList" role="listbox" aria-label="Suggestions" tabindex="0"></div>

            <div class="y-sg-bulk" id="sgBulk">
                <input type="checkbox" class="form-check-input m-0" id="sgCheckAll" title="Select all loaded"
                    aria-label="Select all loaded suggestions">
                <span class="y-sg-bulk-count" id="sgBulkCount">0 selected</span>
                <button type="button" class="btn btn-sm btn-outline-danger" data-bulk="Rejected" disabled>
                    <i class="ti ti-x me-1"></i>Reject
                </button>
                <button type="button" class="btn btn-sm btn-outline-warning" data-bulk="Flagged" disabled>
                    <i class="ti ti-flag me-1"></i>Flag
                </button>
                <button type="button" class="btn btn-sm btn-light" id="sgSelectDone" title="Leave select mode (Esc)">
                    Done
                </button>
            </div>
        </div>

        {{-- Detail --}}
        <div id="sgDetail">
            <div class="card y-sg-detail-empty">
                <div class="y-sg-empty">
                    <i class="ti ti-message-2"></i>
                    <h6>Pick a suggestion</h6>
                    <p class="mb-0 small">Choose one from the list, or press <kbd>J</kbd> to open the next.</p>
                </div>
            </div>
        </div>
    </div>

    {{-- Review (single or bulk) --}}
    <div class="modal fade" id="reviewModal" tabindex="-1" aria-labelledby="reviewModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" id="reviewForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="reviewModalTitle">Review</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3" id="reviewModalText"></p>
                    <label class="form-label" for="reviewNote">Note <span class="text-muted">(optional)</span></label>
                    <textarea class="form-control" id="reviewNote" rows="3" maxlength="1000"
                        placeholder="e.g. This route does not exist."></textarea>
                    <div class="form-text">Press Ctrl + Enter to confirm.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary px-4" id="btnConfirmReview">Confirm</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Keyboard shortcuts --}}
    <div class="modal fade" id="sgKeysModal" tabindex="-1" aria-labelledby="sgKeysTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="sgKeysTitle">Keyboard shortcuts</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <table class="y-keys">
                        <tr><td><kbd>J</kbd><kbd>↓</kbd></td><td>Next</td></tr>
                        <tr><td><kbd>K</kbd><kbd>↑</kbd></td><td>Previous</td></tr>
                        <tr><td><kbd>A</kbd></td><td>Approve</td></tr>
                        <tr><td><kbd>R</kbd></td><td>Reject</td></tr>
                        <tr><td><kbd>F</kbd></td><td>Flag as spam</td></tr>
                        <tr><td><kbd>X</kbd></td><td>Select / unselect (bulk)</td></tr>
                        <tr><td><kbd>/</kbd></td><td>Search</td></tr>
                        <tr><td><kbd>Esc</kbd></td><td>Clear selection</td></tr>
                        <tr><td><kbd>?</kbd></td><td>This list</td></tr>
                    </table>
                    <p class="form-text mb-0 mt-2">After you approve, reject or flag, the next suggestion opens by itself.</p>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            const urls = {
                list: @json(route('backend.suggestions.list')),
                base: @json(url('backend/suggestions')),
                bulk: @json(route('backend.suggestions.bulk-review')),
            };
            const STATUSES = ['Pending', 'Approved', 'Rejected', 'Flagged'];
            const ACTIONS = {
                Approved: { title: 'Approve and apply', btn: 'btn-success', verb: 'Approve',
                    text: 'This adds it to the live data the app shows and rewards the user.' },
                Rejected: { title: 'Reject', btn: 'btn-danger', verb: 'Reject',
                    text: 'The user loses 5 trust points. Nothing is added.' },
                Flagged: { title: 'Flag as spam', btn: 'btn-warning', verb: 'Flag',
                    text: 'The user loses 10 trust points. Nothing is added.' },
            };
            const csrf = document.querySelector('meta[name="csrf-token"]').content;

            const $sg = document.getElementById('sg');
            const $list = document.getElementById('sgList');
            const $detail = document.getElementById('sgDetail');
            const $summary = document.getElementById('sgSummary');
            const $search = document.getElementById('sgSearch');
            const $type = document.getElementById('sgType');
            const $sort = document.getElementById('sgSort');
            const reviewModal = new bootstrap.Modal(document.getElementById('reviewModal'));
            const keysModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('sgKeysModal'));

            const params = new URLSearchParams(location.search);
            const state = {
                status: STATUSES.includes(params.get('status')) ? params.get('status') : 'Pending',
                type: params.get('type') || '',
                sort: params.get('sort') || '',
                search: params.get('search') || '',
                cursor: null,
                done: false,
                loading: false,
                listToken: 0,
                detailToken: 0,
                activeId: params.get('id') ? Number(params.get('id')) : null,
                counts: {},
                selecting: false,
                checked: new Set(),
                pendingAction: null, // {mode: 'single'|'bulk', status, ids}
            };

            $search.value = state.search;
            $type.value = state.type;
            $sort.value = state.sort;

            // ---------------------------------------------------------------- helpers
            const fmt = n => Number(n || 0).toLocaleString('en-IN');
            const rows = () => Array.from($list.querySelectorAll('.y-sg-row'));
            const rowById = id => $list.querySelector(`.y-sg-row[data-id="${Number(id)}"]`);
            const isTyping = el => el && (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName));
            const anyModalOpen = () => !!document.querySelector('.modal.show');

            function filterQuery(extra = {}) {
                const q = new URLSearchParams();
                q.set('status', state.status);
                if (state.type) q.set('type', state.type);
                if (state.sort) q.set('sort', state.sort);
                if (state.search) q.set('search', state.search);
                Object.entries(extra).forEach(([k, v]) => v !== null && v !== undefined && v !== '' && q.set(k, v));
                return q;
            }

            function syncUrl() {
                const q = filterQuery({ id: state.activeId });
                if (q.get('status') === 'Pending') q.delete('status');
                const qs = q.toString();
                history.replaceState(null, '', location.pathname + (qs ? '?' + qs : ''));
            }

            async function send(url, body) {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify(body),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const first = data.errors ? Object.values(data.errors)[0] : null;
                    throw new Error((first && first[0]) || data.message || 'Something went wrong.');
                }
                return data;
            }

            // ---------------------------------------------------------------- counts & summary
            function renderCounts() {
                document.querySelectorAll('.y-sg-tab').forEach(tab => {
                    const s = tab.dataset.status;
                    const active = s === state.status;
                    tab.classList.toggle('active', active);
                    tab.setAttribute('aria-selected', active ? 'true' : 'false');
                    tab.querySelector('[data-count]').textContent = s in state.counts ? fmt(state.counts[s]) : '–';
                });

                const total = state.counts[state.status] || 0;
                const shown = rows().length;
                const filtered = state.type || state.search;
                $summary.innerHTML = '';
                const strong = document.createElement('strong');
                strong.textContent = fmt(total);
                $summary.append(strong, ` ${state.status.toLowerCase()}${filtered ? ' matching' : ''}` +
                    (shown && shown < total ? ` · showing ${fmt(shown)}` : ''));

                document.getElementById('sgSelectToggle').classList.toggle('d-none', state.status !== 'Pending');
            }

            function renderPendingPill() {
                // Only when no type/search filter, so the pill keeps meaning "everything waiting".
                if (state.type || state.search || !('Pending' in state.counts)) return;
                const n = state.counts.Pending;
                const pill = document.getElementById('sgPendingPill');
                pill.className = 'y-pill ' + (n > 0 ? 'y-tone-warn' : 'y-tone-good');
                pill.querySelector('i').className = 'ti ' + (n > 0 ? 'ti-clock' : 'ti-circle-check');
                pill.querySelector('span').textContent = n > 0 ? `${fmt(n)} waiting for review` : 'Nothing waiting';
            }

            // ---------------------------------------------------------------- list (infinite scroll)
            const sentinel = document.createElement('div');
            sentinel.className = 'y-sg-more';

            async function loadList(reset) {
                if (reset) {
                    state.listToken++;
                    state.cursor = null;
                    state.done = false;
                    state.loading = false;
                    $list.innerHTML = '';
                    $list.scrollTop = 0;
                }
                if (state.loading || state.done) return;

                const token = state.listToken;
                state.loading = true;
                sentinel.textContent = 'Loading…';
                $list.append(sentinel);

                try {
                    const res = await fetch(urls.list + '?' + filterQuery({ cursor: state.cursor }), { headers: { 'Accept': 'application/json' } });
                    if (!res.ok) throw new Error('list');
                    const data = await res.json();
                    if (token !== state.listToken) return; // filters changed while loading

                    sentinel.insertAdjacentHTML('beforebegin', data.html);
                    state.cursor = data.next_cursor;
                    state.done = !data.next_cursor;
                    state.counts = data.counts || {};
                    decorateRows();
                    renderCounts();
                    renderPendingPill();
                    renderEnd();
                    requestAnimationFrame(fillIfShort); // runs after `finally` clears loading

                    if (reset) afterFirstPage();
                } catch (e) {
                    if (token === state.listToken) {
                        sentinel.textContent = 'Could not load. Scroll to try again.';
                        toastr.error('Failed to load suggestions.');
                    }
                } finally {
                    if (token === state.listToken) state.loading = false;
                }
            }

            function renderEnd() {
                if (!rows().length) {
                    const filtered = state.type || state.search;
                    sentinel.innerHTML = `<div class="y-sg-empty"><i class="ti ti-inbox"></i><h6>${filtered ? 'No matches' : 'Nothing here'}</h6>
                        <p class="mb-0 small">${filtered ? 'Try another search or type.' : (state.status === 'Pending' ? 'All caught up. Nothing waiting for review.' : 'No suggestions with this status yet.')}</p></div>`;
                } else {
                    sentinel.textContent = state.done ? "That's all." : '';
                }
            }

            function decorateRows() {
                rows().forEach(row => {
                    const id = Number(row.dataset.id);
                    const on = id === state.activeId;
                    row.classList.toggle('is-active', on);
                    row.setAttribute('aria-selected', on ? 'true' : 'false');
                    const box = row.querySelector('.y-sg-check');
                    box.checked = state.checked.has(id);
                    row.classList.toggle('is-checked', box.checked);
                });
            }

            let deepLinkId = state.activeId; // ?id= from the URL, honoured once even if it's not on the first page

            function afterFirstPage() {
                const wanted = state.activeId && (rowById(state.activeId) || state.activeId === deepLinkId) ? state.activeId : null;
                deepLinkId = null;
                if (wanted) {
                    openItem(wanted);
                } else {
                    const first = rows()[0];
                    first ? openItem(Number(first.dataset.id)) : showEmptyDetail();
                }
            }

            // The observer only fires on a change, so keep loading while the end marker is still on screen.
            function fillIfShort() {
                if (state.done || state.loading) return;
                const list = $list.getBoundingClientRect();
                if (sentinel.getBoundingClientRect().top < list.bottom + 200) loadList(false);
            }

            new IntersectionObserver(entries => {
                if (entries.some(e => e.isIntersecting)) loadList(false);
            }, { root: $list, rootMargin: '200px' }).observe(sentinel);

            // ---------------------------------------------------------------- detail
            function showEmptyDetail() {
                state.activeId = null;
                syncUrl();
                $detail.innerHTML = `<div class="card y-sg-detail-empty"><div class="y-sg-empty"><i class="ti ti-circle-check"></i>
                    <h6>Nothing to show</h6><p class="mb-0 small">No suggestion is open.</p></div></div>`;
            }

            async function openItem(id) {
                id = Number(id);
                state.activeId = id;
                decorateRows();
                const row = rowById(id);
                if (row) row.scrollIntoView({ block: 'nearest' });
                syncUrl();

                const token = ++state.detailToken;
                $detail.style.opacity = '.55';
                try {
                    const res = await fetch(`${urls.base}/${id}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    const html = await res.text();
                    if (token !== state.detailToken) return;
                    $detail.innerHTML = html;
                } catch (e) {
                    if (token === state.detailToken) toastr.error('Failed to load details.');
                } finally {
                    if (token === state.detailToken) $detail.style.opacity = '';
                }
            }

            async function move(delta) {
                const all = rows();
                if (!all.length) return;
                let idx = all.findIndex(r => Number(r.dataset.id) === state.activeId);
                let target = idx === -1 ? all[0] : all[idx + delta];

                if (!target && delta > 0 && !state.done) {
                    await loadList(false);
                    target = rows()[idx + delta];
                }
                if (target) openItem(Number(target.dataset.id));
            }

            // ---------------------------------------------------------------- review (single)
            function currentPendingId() {
                const card = $detail.querySelector('.y-sg-detail');
                return card && card.dataset.status === 'Pending' ? Number(card.dataset.id) : null;
            }

            function askReview(status, ids, mode) {
                const a = ACTIONS[status];
                state.pendingAction = { mode, status, ids };
                document.getElementById('reviewModalTitle').textContent =
                    mode === 'bulk' ? `${a.verb} ${ids.length} suggestion${ids.length === 1 ? '' : 's'}` : `${a.title} #${ids[0]}`;
                document.getElementById('reviewModalText').textContent = a.text;
                const btn = document.getElementById('btnConfirmReview');
                btn.className = `btn ${a.btn} px-4`;
                btn.textContent = mode === 'bulk' ? `${a.verb} ${ids.length}` : a.verb;
                document.getElementById('reviewNote').value = '';
                reviewModal.show();
            }

            document.getElementById('reviewModal').addEventListener('shown.bs.modal', () => {
                const action = state.pendingAction;
                // Approve: focus the button so Enter confirms. Reject/flag: focus the note.
                (action && action.status === 'Approved' ? document.getElementById('btnConfirmReview') : document.getElementById('reviewNote')).focus();
            });

            document.getElementById('reviewNote').addEventListener('keydown', e => {
                if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
                    e.preventDefault();
                    document.getElementById('reviewForm').requestSubmit();
                }
            });

            document.getElementById('reviewForm').addEventListener('submit', async e => {
                e.preventDefault();
                const action = state.pendingAction;
                if (!action) return;
                const note = document.getElementById('reviewNote').value.trim() || null;
                const btn = document.getElementById('btnConfirmReview');
                btn.disabled = true;

                try {
                    if (action.mode === 'bulk') {
                        await submitBulk(action, note);
                    } else {
                        await submitSingle(action, note);
                    }
                    state.pendingAction = null;
                    reviewModal.hide();
                } catch (err) {
                    toastr.error(err.message);
                } finally {
                    btn.disabled = false;
                }
            });

            async function submitSingle(action, note) {
                const id = action.ids[0];
                const data = await send(`${urls.base}/${id}/review`, {
                    status: action.status,
                    review_note: note,
                    queue: { status: state.status, type: state.type || null, sort: state.sort || null, search: state.search || null },
                });
                toastr.success(data.message);

                // Move counts locally, take the row out, open the next one.
                state.counts[state.status] = Math.max(0, (state.counts[state.status] || 0) - 1);
                state.counts[action.status] = (state.counts[action.status] || 0) + 1;

                const row = rowById(id);
                const nextRow = row ? (row.nextElementSibling?.classList.contains('y-sg-row') ? row.nextElementSibling : row.previousElementSibling) : null;
                state.checked.delete(id);
                if (row) row.remove();
                renderCounts();
                renderPendingPill();
                renderEnd();
                updateBulk();

                const nextId = nextRow?.classList.contains('y-sg-row') ? Number(nextRow.dataset.id) : data.next_id;
                if (nextId) {
                    openItem(nextId);
                } else if (!state.done) {
                    await loadList(false);
                    const first = rows()[0];
                    first ? openItem(Number(first.dataset.id)) : showEmptyDetail();
                } else {
                    showEmptyDetail();
                }
            }

            // ---------------------------------------------------------------- bulk (reject / flag only)
            function setSelecting(on) {
                state.selecting = on && state.status === 'Pending';
                $sg.classList.toggle('is-selecting', state.selecting);
                if (!state.selecting) state.checked.clear();
                decorateRows();
                updateBulk();
            }

            function toggleCheck(id, force) {
                id = Number(id);
                const on = force === undefined ? !state.checked.has(id) : force;
                on ? state.checked.add(id) : state.checked.delete(id);
                decorateRows();
                updateBulk();
            }

            function updateBulk() {
                const n = state.checked.size;
                document.getElementById('sgBulkCount').textContent = `${fmt(n)} selected`;
                document.querySelectorAll('[data-bulk]').forEach(b => b.disabled = n === 0 || n > 100);
                const all = rows();
                const box = document.getElementById('sgCheckAll');
                box.checked = all.length > 0 && all.every(r => state.checked.has(Number(r.dataset.id)));
                box.indeterminate = n > 0 && !box.checked;
                if (n > 100) document.getElementById('sgBulkCount').textContent = `${fmt(n)} selected (max 100)`;
            }

            async function submitBulk(action, note) {
                const data = await send(urls.bulk, { ids: action.ids, status: action.status, review_note: note });
                (data.skipped && data.skipped.length ? toastr.warning : toastr.success)(data.message);
                state.checked.clear();
                updateBulk();
                const keepOpen = state.activeId && !action.ids.includes(state.activeId) ? state.activeId : null;
                state.activeId = keepOpen;
                await loadList(true);
            }

            document.getElementById('sgSelectToggle').addEventListener('click', () => setSelecting(!state.selecting));
            document.getElementById('sgSelectDone').addEventListener('click', () => setSelecting(false));
            document.getElementById('sgCheckAll').addEventListener('change', e => {
                rows().forEach(r => e.target.checked ? state.checked.add(Number(r.dataset.id)) : state.checked.delete(Number(r.dataset.id)));
                decorateRows();
                updateBulk();
            });
            document.querySelectorAll('[data-bulk]').forEach(btn => btn.addEventListener('click', () => {
                if (state.checked.size) askReview(btn.dataset.bulk, Array.from(state.checked), 'bulk');
            }));

            // ---------------------------------------------------------------- filters
            function applyFilters() {
                state.activeId = null;
                setSelecting(false);
                syncUrl();
                loadList(true);
            }

            document.querySelectorAll('.y-sg-tab').forEach(tab => tab.addEventListener('click', () => {
                if (tab.dataset.status === state.status) return;
                state.status = tab.dataset.status;
                applyFilters();
            }));

            let searchTimer;
            $search.addEventListener('input', () => {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(() => {
                    const value = $search.value.trim();
                    if (value === state.search) return;
                    state.search = value;
                    applyFilters();
                }, 350);
            });
            $search.addEventListener('keydown', e => {
                if (e.key === 'Escape') { $search.blur(); }
                if (e.key === 'Enter') { e.preventDefault(); $list.focus(); }
            });
            $type.addEventListener('change', () => { state.type = $type.value; applyFilters(); });
            $sort.addEventListener('change', () => { state.sort = $sort.value; applyFilters(); });

            // ---------------------------------------------------------------- clicks
            $list.addEventListener('click', e => {
                const row = e.target.closest('.y-sg-row');
                if (!row) return;
                const id = Number(row.dataset.id);
                if (e.target.classList.contains('y-sg-check')) {
                    toggleCheck(id, e.target.checked);
                    return;
                }
                openItem(id);
            });

            $detail.addEventListener('click', async e => {
                const reveal = e.target.closest('[data-reveal-phone]');
                if (reveal) {
                    reveal.disabled = true;
                    try {
                        const res = await fetch(reveal.dataset.revealPhone, { headers: { 'Accept': 'application/json' } });
                        const data = await res.json();
                        if (!res.ok || !data.phone) throw new Error(data.message || 'Could not load the number.');
                        const box = reveal.closest('[data-phone-box]');
                        const link = document.createElement('a');
                        link.href = 'tel:' + String(data.phone).replace(/[^\d+]/g, '');
                        link.textContent = data.phone;
                        link.className = 'fw-semibold';
                        box.querySelector('[data-phone-text]').replaceWith(link);
                        reveal.remove();
                    } catch (err) {
                        reveal.disabled = false;
                        toastr.error(err.message);
                    }
                    return;
                }

                const btn = e.target.closest('[data-review]');
                const id = currentPendingId();
                if (btn && id) askReview(btn.dataset.review, [id], 'single');
            });

            // ---------------------------------------------------------------- keyboard
            document.addEventListener('keydown', e => {
                if (e.ctrlKey || e.metaKey || e.altKey) return;
                if (anyModalOpen() || isTyping(e.target)) return;

                const key = e.key;
                const handled = () => e.preventDefault();

                if (key === 'j' || key === 'J' || key === 'ArrowDown') { handled(); move(1); }
                else if (key === 'k' || key === 'K' || key === 'ArrowUp') { handled(); move(-1); }
                else if (key === '/') { handled(); $search.focus(); $search.select(); }
                else if (key === '?') { handled(); keysModal.show(); }
                else if (key === 'Escape') {
                    if (state.checked.size) { state.checked.clear(); decorateRows(); updateBulk(); }
                    else if (state.selecting) setSelecting(false);
                }
                else if (key === 'x' || key === 'X') {
                    if (state.status !== 'Pending' || !state.activeId) return;
                    handled();
                    if (!state.selecting) setSelecting(true);
                    toggleCheck(state.activeId);
                }
                else if (['a', 'A', 'r', 'R', 'f', 'F'].includes(key)) {
                    const id = currentPendingId();
                    if (!id) return;
                    handled();
                    const status = { a: 'Approved', r: 'Rejected', f: 'Flagged' }[key.toLowerCase()];
                    askReview(status, [id], 'single');
                }
            });

            // ---------------------------------------------------------------- go
            loadList(true);
        })();
    </script>
@endpush
