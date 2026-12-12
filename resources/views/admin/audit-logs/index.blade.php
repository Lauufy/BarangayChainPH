@extends('layouts.admin')

@section('title', 'Audit Logs')

@section('content')
    <div class="admin-module space-y-5">
        <x-admin.page-header title="Audit Logs"
            text="Review accountable actions across services, identity checks, and system operations." />

        <nav aria-label="Audit log categories" class="overflow-x-auto border-b border-slate-200 dark:border-slate-700">
            <div class="flex min-w-max gap-1">
                @foreach ($categories as $category => $label)
                    @php($tabQuery = array_merge(request()->except(['page', 'category']), ['category' => $category]))
                    <a href="{{ route('admin.audit-logs.index', $tabQuery) }}" data-live-query-nav="audit-logs-results"
                        @if ($activeCategory === $category) aria-current="page" @endif
                        class="-mb-px border-b-2 px-3 py-3 text-sm font-medium transition {{ $activeCategory === $category ? 'border-blue-600 text-blue-700 dark:border-blue-400 dark:text-blue-300' : 'border-transparent text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white' }}">
                        {{ $label }}
                    </a>
                @endforeach
            </div>
        </nav>

        {{-- Audit directory --}}
        @if ($fullPage)
            @include('admin.audit-logs.partials.table', $tableData)
        @else
            <x-lazy
                :url="route('admin.audit-logs.sections.table', request()->query())"
                :fallback-url="route('admin.audit-logs.index', array_merge(request()->query(), ['full' => 1]))"
                trigger="visible"
                skeleton="table"
                :rows="20"
                :cols="6"
                scope="audit-logs"
            />
        @endif
    </div>

    {{-- Changes modal (filled by the script below). --}}
    <x-admin.modal id="audit-dialog" title="Change details" size="max-w-lg">
        <div class="space-y-5 px-6 py-5">
            <dl class="grid grid-cols-[8rem_minmax(0,1fr)] gap-x-3 gap-y-2 text-sm">
                <dt class="text-slate-500 dark:text-(--gray-300)">Audit ID</dt>
                <dd id="audit-id" class="wrap-break-word font-medium"></dd>
                <dt class="text-slate-500 dark:text-(--gray-300)">Performed by</dt>
                <dd id="audit-user" class="wrap-break-word font-medium"></dd>
                <dt class="text-slate-500 dark:text-(--gray-300)">Actor ID and role</dt>
                <dd id="audit-actor" class="wrap-break-word"></dd>
                <dt class="text-slate-500 dark:text-(--gray-300)">Module</dt>
                <dd id="audit-module" class="wrap-break-word"></dd>
                <dt class="text-slate-500 dark:text-(--gray-300)">Action</dt>
                <dd id="audit-action" class="wrap-break-word"></dd>
                <dt class="text-slate-500 dark:text-(--gray-300)">Affected record</dt>
                <dd id="audit-record" class="wrap-break-word font-medium"></dd>
                <dt class="text-slate-500 dark:text-(--gray-300)">Outcome</dt>
                <dd id="audit-outcome" class="wrap-break-word"></dd>
                <dt class="text-slate-500 dark:text-(--gray-300)">Date and time</dt>
                <dd id="audit-date" class="wrap-break-word"></dd>
            </dl>

            <div>
                <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-(--blue-700) dark:text-(--celadon-500)">Changes</p>
                <div id="audit-changes" class="divide-y divide-slate-100 rounded-sm border border-slate-200 dark:divide-white/10 dark:border-white/10"></div>
            </div>
        </div>

        <x-slot:footer>
            <div class="flex justify-end">
                <button type="button" data-modal-close
                    class="inline-flex h-9 items-center rounded-sm border border-slate-300 px-4 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--blue-500) dark:border-white/20 dark:text-(--gray-200) dark:hover:bg-white/10 dark:focus-visible:ring-(--celadon-500)">
                    Close
                </button>
            </div>
        </x-slot:footer>
    </x-admin.modal>

    <script>
        (function () {
            if (window.__auditLogsBound) return;
            window.__auditLogsBound = true;

            function el(tag, cls, text) {
                var node = document.createElement(tag);
                if (cls) node.className = cls;
                if (text != null) node.textContent = text;
                return node;
            }

            var ARROW =
                '<svg class="size-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';

            function parseChanges(text) {
                return String(text || '')
                    .split(';')
                    .map(function (s) { return s.trim(); })
                    .filter(Boolean)
                    .map(function (part) {
                        var i = part.indexOf(':');
                        if (i === -1) return { raw: part };

                        var field = part.slice(0, i).trim();
                        var rest = part.slice(i + 1).trim();
                        var sides = rest.split('->');

                        if (sides.length === 2) {
                            return { field: field, from: sides[0].trim(), to: sides[1].trim() };
                        }
                        return { field: field, raw: rest };
                    });
            }

            function isEmptyValue(v) {
                return v === '' || /^(empty|null|none|n\/a|-)$/i.test(v);
            }

            function valueChip(value, kind) {
                if (isEmptyValue(value)) {
                    return el('span', 'rounded-sm bg-slate-100 px-2 py-1 text-sm italic text-slate-400 dark:bg-white/5 dark:text-(--gray-400)', 'Empty');
                }
                var cls = kind === 'from'
                    ? 'wrap-break-word rounded-sm bg-slate-100 px-2 py-1 text-sm text-slate-500 line-through decoration-slate-400 dark:bg-white/5 dark:text-(--gray-300)'
                    : 'wrap-break-word rounded-sm bg-blue-600/10 px-2 py-1 text-sm font-medium text-blue-700 dark:bg-(--celadon-500)/10 dark:text-(--celadon-500)';
                return el('span', cls, value);
            }

            function renderChanges(container, text) {
                container.textContent = '';
                var rows = parseChanges(text);

                if (!rows.length) {
                    container.appendChild(el('p', 'px-3 py-3 text-sm text-slate-400 dark:text-(--gray-400)', 'No details recorded.'));
                    return;
                }

                rows.forEach(function (row) {
                    var item = el('div', 'px-3 py-2.5');

                    if (row.field) {
                        item.appendChild(el('p', 'mb-1.5 text-xs font-semibold text-slate-600 dark:text-(--celadon-500)', row.field));
                    }

                    if (row.from !== undefined) {
                        var line = el('div', 'flex flex-wrap items-center gap-2');
                        line.appendChild(valueChip(row.from, 'from'));
                        var arrow = el('span', 'inline-flex');
                        arrow.innerHTML = ARROW;
                        line.appendChild(arrow);
                        line.appendChild(valueChip(row.to, 'to'));
                        item.appendChild(line);
                    } else {
                        item.appendChild(el('p', 'wrap-break-word text-sm text-slate-700 dark:text-(--gray-200)', row.raw));
                    }

                    container.appendChild(item);
                });
            }

            function openDialog(d) {
                var modal = document.getElementById('audit-dialog');

                if (modal.parentElement !== document.body) document.body.appendChild(modal);

                document.querySelectorAll('#audit-dialog').forEach(function (m) {
                    if (m !== modal) m.remove();
                });

                document.getElementById('audit-id').textContent = d.id || '—';
                document.getElementById('audit-user').textContent = d.user || '—';
                document.getElementById('audit-actor').textContent = (d.userId || '—') + ' · ' + (d.role || 'Unknown');
                document.getElementById('audit-module').textContent = d.module || '—';
                document.getElementById('audit-action').textContent = d.action || '—';
                document.getElementById('audit-record').textContent = d.record || '—';
                document.getElementById('audit-outcome').textContent = d.outcome || 'Unknown';
                document.getElementById('audit-date').textContent = d.date || '—';
                renderChanges(document.getElementById('audit-changes'), d.changes);

                modal.classList.remove('hidden');
                modal.classList.add('flex');
            }

            document.addEventListener('click', function (e) {
                var filters = document.getElementById('audit-filters');
                if (filters && filters.open && !filters.contains(e.target)) {
                    filters.open = false;
                }

                var opener = e.target.closest('[data-audit-open]');
                if (opener) openDialog(opener.dataset);
            });

            document.addEventListener('keydown', function (e) {
                if (e.key !== 'Escape') return;
                var filters = document.getElementById('audit-filters');
                if (filters && filters.open) filters.open = false;
            });
        })();
    </script>
@endsection
