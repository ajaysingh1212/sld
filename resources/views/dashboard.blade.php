<x-layouts::app title="Business intelligence">
    @php
        // Time ke hisaab se greeting
        $hour = now()->hour;
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    @endphp

    <style>
        /* Saari styling .dx ke andar scoped hai, baaki app pe asar nahi padega */
        .dash-workspace.dx {
            --dx-ink: #0f172a; --dx-muted: #64748b; --dx-line: #e6eaf2;
            --dx-surface: #ffffff; --dx-soft: #f8fafc; --dx-brand: #4f46e5; --dx-brand-2: #06b6d4;
            --dx-shadow: 0 1px 2px rgb(15 23 42 / .04), 0 12px 32px -18px rgb(15 23 42 / .18);
            color: var(--dx-ink);
        }
        .dark .dash-workspace.dx {
            --dx-ink: #f1f5f9; --dx-muted: #94a3b8; --dx-line: #273247;
            --dx-surface: #111a2e; --dx-soft: #0d1526;
            --dx-shadow: 0 16px 36px -20px rgb(0 0 0 / .7);
        }

        /* Hero */
        .dx .dash-hero {
            position: relative; isolation: isolate; overflow: hidden;
            display: flex; align-items: center; justify-content: space-between; gap: 24px;
            padding: 34px 38px; margin-bottom: 22px; border-radius: 24px; color: #fff;
            border: 1px solid rgb(255 255 255 / .09);
            background:
                radial-gradient(600px 280px at 88% -10%, rgb(6 182 212 / .32), transparent 65%),
                radial-gradient(520px 300px at 30% 120%, rgb(124 58 237 / .38), transparent 68%),
                linear-gradient(125deg, #070b1a, #111a3a 55%, #1b1854);
            box-shadow: 0 24px 50px -28px rgb(30 27 75 / .75);
        }
        .dx .dash-hero::before {
            content: ''; position: absolute; inset: 0; z-index: -1; pointer-events: none;
            background-image: linear-gradient(rgb(255 255 255 / .045) 1px, transparent 1px),
                              linear-gradient(90deg, rgb(255 255 255 / .045) 1px, transparent 1px);
            background-size: 36px 36px;
            -webkit-mask-image: linear-gradient(100deg, #000, transparent 75%);
            mask-image: linear-gradient(100deg, #000, transparent 75%);
        }
        .dx .dash-hero h1 {
            color: #fff; margin: 10px 0 8px; font-weight: 700; line-height: 1.1;
            font-size: clamp(27px, 3vw, 42px); letter-spacing: -.035em;
        }
        .dx .dash-hero h1 span { color: #22d3ee; }
        .dx .dash-hero p { color: #cbd5e1; max-width: 560px; }
        .dx .dash-hero p b { color: #fff; font-weight: 600; }
        .dx .dash-hero .eyebrow { color: #a5b4fc; display: flex; align-items: center; gap: 8px; }
        .dx .dash-live-dot {
            width: 8px; height: 8px; border-radius: 50%; background: #34d399;
            animation: dx-pulse 2s infinite;
        }
        @keyframes dx-pulse {
            0% { box-shadow: 0 0 0 0 rgb(52 211 153 / .65); }
            70% { box-shadow: 0 0 0 9px rgb(52 211 153 / 0); }
            100% { box-shadow: 0 0 0 0 rgb(52 211 153 / 0); }
        }
        .dx .dash-hero-tags { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 20px; }
        .dx .dash-hero-tags > span {
            display: inline-flex; align-items: center; gap: 7px; padding: 7px 12px;
            border-radius: 999px; font-size: 12px; font-weight: 500; color: #e2e8f0;
            background: rgb(255 255 255 / .07); border: 1px solid rgb(255 255 255 / .12);
            backdrop-filter: blur(10px);
        }
        .dx .dash-hero-tags svg { width: 14px; height: 14px; }
        .dx .dash-hero-art { color: #67e8f9; }

        /* Cards / sections */
        .dx .dash-insights-column { display: flex; flex-direction: column; gap: 20px; min-width: 0; }
        .dx .dash-insights-column > .card {
            margin: 0; border-radius: 20px; background: var(--dx-surface);
            border: 1px solid var(--dx-line); box-shadow: var(--dx-shadow);
        }
        .dx .dash-filter-card, .dx .dash-explorer, .dx .recent-card { padding: 22px; }
        .dx .dash-insights-column h2 { letter-spacing: -.02em; font-weight: 650; color: var(--dx-ink); }
        .dx .muted { color: var(--dx-muted); }
        .dx .small-pill {
            border-radius: 999px; padding: 6px 11px; font-size: 10.5px; font-weight: 650;
            letter-spacing: .07em; color: var(--dx-brand);
            background: color-mix(in srgb, var(--dx-brand) 10%, transparent);
            border: 1px solid color-mix(in srgb, var(--dx-brand) 18%, transparent);
        }

        /* KPI cards */
        .dx .dash-stats {
            display: grid; gap: 14px; margin: 0;
            grid-template-columns: repeat(auto-fit, minmax(min(220px, 100%), 1fr));
            transition: opacity .25s;
        }
        .dx .dash-stats.is-loading { opacity: .5; pointer-events: none; }
        .dx .dash-stat {
            position: relative; overflow: hidden; text-align: left; min-width: 0;
            padding: 19px; border-radius: 18px; color: var(--dx-ink);
            background: linear-gradient(155deg, var(--dx-surface) 55%, var(--dx-soft));
            border: 1px solid var(--dx-line); box-shadow: var(--dx-shadow);
            transition: transform .25s, box-shadow .25s, border-color .25s;
        }
        .dx .dash-stat:hover {
            transform: translateY(-3px);
            border-color: color-mix(in srgb, var(--dx-brand) 35%, var(--dx-line));
            box-shadow: 0 20px 36px -22px rgb(79 70 229 / .5);
        }
        .dx .dash-stat:focus-visible, .dx .dash-quick-links a:focus-visible {
            outline: 2px solid var(--dx-brand); outline-offset: 2px;
        }
        .dx .dash-stat strong {
            display: block; margin: 12px 0 4px; font-size: clamp(21px, 2vw, 28px);
            letter-spacing: -.03em; font-variant-numeric: tabular-nums; overflow-wrap: anywhere;
        }
        .dx .dash-stat small { color: var(--dx-muted); }
        .dx .dash-stat-top, .dx .dash-stat-bottom {
            display: flex; align-items: center; justify-content: space-between; gap: 8px;
        }
        .dx .dash-stat-top { font-size: 12.5px; font-weight: 550; color: var(--dx-muted); }
        .dx .dash-card-filter {
            display: grid; place-items: center; width: 34px; height: 34px; flex: none;
            border-radius: 11px; color: #fff;
            background: linear-gradient(135deg, var(--dx-brand), var(--dx-brand-2));
            box-shadow: 0 8px 16px -8px var(--dx-brand);
        }
        .dx .dash-card-filter svg { width: 17px; height: 17px; }
        .dx .dash-stat-bottom {
            position: relative; z-index: 1; margin-top: 18px; padding-top: 12px;
            border-top: 1px solid var(--dx-line);
            font-size: 11.5px; font-weight: 600; color: var(--dx-brand);
        }
        .dx .dash-spark {
            position: absolute; right: 16px; bottom: 49px; width: 86px; height: 25px;
            opacity: .13; pointer-events: none;
        }
        .dx .dash-spark path { fill: none; stroke: var(--dx-brand); stroke-width: 2.5; }

        /* Quick actions */
        .dx .dash-quick { padding: 24px; }
        .dx .dash-quick .eyebrow { color: var(--dx-brand); }
        .dx .dash-quick-links {
            display: grid; gap: 10px; margin-top: 16px; width: 100%;
            grid-template-columns: repeat(auto-fit, minmax(min(190px, 100%), 1fr));
        }
        .dx .dash-quick-links a {
            display: flex; align-items: center; gap: 11px; padding: 13px 14px;
            border-radius: 14px; font-size: 13px; font-weight: 600; color: var(--dx-ink);
            background: var(--dx-soft); border: 1px solid var(--dx-line);
            transition: all .22s;
        }
        .dx .dash-quick-links a svg { width: 19px; height: 19px; color: var(--dx-brand); }
        .dx .dash-quick-links a > span { margin-left: auto; transition: transform .22s; }
        .dx .dash-quick-links a:hover {
            color: #fff; border-color: transparent; transform: translateY(-2px);
            background: linear-gradient(115deg, #4338ca, #6d28d9);
        }
        .dx .dash-quick-links a:hover svg { color: #fff; }
        .dx .dash-quick-links a:hover > span { transform: translate(3px, -3px); }

        /* Table */
        .dx .recent-card .table-wrap {
            overflow-x: auto; margin-top: 16px;
            border: 1px solid var(--dx-line); border-radius: 14px;
        }
        .dx .recent-card table { width: 100%; min-width: 850px; border-collapse: collapse; }
        .dx .recent-card th {
            padding: 12px 14px; font-size: 10.5px; letter-spacing: .09em;
            color: var(--dx-muted); background: var(--dx-soft);
            border-bottom: 1px solid var(--dx-line);
        }
        .dx .recent-card td {
            padding: 13px 14px; border-bottom: 1px solid var(--dx-line); transition: background .18s;
        }
        .dx .recent-card tbody tr:last-child td { border-bottom: 0; }
        .dx .recent-card tbody tr:hover td {
            background: color-mix(in srgb, var(--dx-brand) 4%, transparent);
        }
        .dx .recent-card .record-name { font-weight: 600; color: var(--dx-ink); }
        .dx .recent-card .record-name:hover { color: var(--dx-brand); }
        .dx .recent-card .table-subtext { display: block; color: var(--dx-muted); }
        .dx .recent-card .amount { text-align: right; font-weight: 650; font-variant-numeric: tabular-nums; }

        /* Modal */
        .dx .dash-modal {
            border-radius: 24px; border: 1px solid var(--dx-line);
            background: var(--dx-surface); color: var(--dx-ink);
            box-shadow: 0 40px 90px -30px rgb(2 6 23 / .65);
        }
        .dx .dash-modal::backdrop { background: rgb(5 10 25 / .6); backdrop-filter: blur(7px); }
        .dx .dash-close {
            display: grid; place-items: center; width: 38px; height: 38px; border-radius: 12px;
            font-size: 22px; background: var(--dx-soft); border: 1px solid var(--dx-line);
            transition: all .22s;
        }
        .dx .dash-close:hover { color: #fff; background: #e11d48; border-color: #e11d48; }

        @media (max-width: 768px) {
            .dx .dash-hero { padding: 25px 20px; border-radius: 19px; }
            .dx .dash-hero-art { display: none; }
            .dx .dash-filter-card, .dx .dash-explorer, .dx .recent-card, .dx .dash-quick { padding: 16px; }
        }
        @media (prefers-reduced-motion: reduce) {
            .dx *, .dx *::before, .dx *::after { animation: none !important; transition: none !important; }
        }
    </style>

    <div class="dash-workspace dx" x-data="dashboardExplorer(@js($dashboard), @js(route('dashboard')))">
        {{-- Hero section --}}
        <header class="dash-hero">
            <div>
                <div class="eyebrow"><span class="dash-live-dot"></span> YOUR BUSINESS, IN FOCUS</div>
                <h1>Clarity in every number<span>.</span></h1>
                <p>{{ $greeting }}, <b>{{ explode(' ', auth()->user()->name)[0] }}</b>. Your entire workspace, one powerful perspective.</p>
                <div class="dash-hero-tags">
                    <span><x-sld-icon name="shield" /> {{ auth()->user()->isAdministrator() ? 'Organization view' : 'My workspace' }}</span>
                    <span>Live business data</span>
                    <span>{{ today()->format('D, d M Y') }}</span>
                </div>
            </div>
            <div class="dash-hero-art" aria-hidden="true">
                <div class="dash-orbit"></div>
                <div class="dash-orbit second"></div>
                <svg viewBox="0 0 260 120"><path d="M0 95 C30 95 25 65 55 70 S85 105 110 58 S155 90 175 35 S215 60 260 10" fill="none" stroke="currentColor" stroke-width="3"/><path d="M0 115 C35 110 50 85 80 92 S120 55 150 70 S200 30 260 40" fill="none" stroke="currentColor" stroke-opacity=".25" stroke-width="2"/></svg>
                <span class="dash-art-label">THE BIGGER PICTURE ↗</span>
            </div>
        </header>

        <div class="dash-two-column">
            <div class="dash-insights-column">
                {{-- Filters --}}
                <section class="card dash-filter-card">
                    <div class="dash-section-heading">
                        <div><h2>Make the data yours</h2><p class="muted">One filter set. Every card, chart and list in sync.</p></div>
                        <span class="small-pill">{{ count(\App\DashboardAnalytics::METRICS) }} INSIGHTS</span>
                    </div>
                    @include('partials.dashboard-filters')
                </section>

                {{-- KPI cards --}}
                <div class="dash-stats" :class="{ 'is-loading': loading }">
                    <template x-for="(card, index) in data.cards" :key="card.key">
                        <button type="button" class="dash-stat" :class="'tone-' + card.tone" @click="openCard(card.key)" :aria-label="'Explore ' + card.label + ' with filters and charts'" :style="{ animationDelay: index * 35 + 'ms' }">
                            <div class="dash-stat-top"><span x-text="card.label"></span><span class="dash-card-filter"><x-sld-icon name="chart" /></span></div>
                            <strong x-text="format(card.value, card.money)"></strong>
                            <small x-text="card.caption"></small>
                            <div class="dash-stat-bottom"><span>Filter & explore</span><span>↗</span></div>
                            <svg class="dash-spark" viewBox="0 0 120 30" aria-hidden="true"><path d="M0 25 C10 24 10 12 25 17 S40 27 52 12 S72 22 85 9 S105 15 120 2"/></svg>
                        </button>
                    </template>
                </div>

                {{-- Chart --}}
                <section class="card dash-explorer">@include('partials.dashboard-chart')</section>

                {{-- Quick actions --}}
                <section class="card dash-quick">
                    <div><div class="eyebrow">KEEP THINGS MOVING</div><h2>Your next move</h2><p class="muted">Quick access to your everyday work.</p></div>
                    <div class="dash-quick-links">
                        @foreach(['sales-invoice' => ['New invoice', 'file'], 'purchase' => ['Record purchase', 'cart'], 'parties' => ['Add party', 'users'], 'items' => ['Add item', 'box']] as $key => [$label, $icon])
                            @if(auth()->user()->hasModulePermission($key, 'create'))
                                <a href="{{ route('workspace.create', $key) }}"><x-sld-icon :name="$icon" />{{ $label }}<span>↗</span></a>
                            @endif
                        @endforeach
                        @can('create', \App\Models\Activation::class)
                            <a href="{{ route('activations.create') }}"><x-sld-icon name="shield" />New activation<span>↗</span></a>
                        @endcan
                    </div>
                </section>

                {{-- Insight modal --}}
                <dialog class="dash-modal" x-data="dashboardExplorer(@js($dashboard), @js(route('dashboard')))" @dashboard-detail.window="filters = { ...$event.detail }; error = ''; $el.showModal(); refresh()" @click="if ($event.target === $el) $el.close()" @close="requestVersion++; loading = false">
                    <div class="dash-modal-top">
                        <div><div class="eyebrow">A CLOSER LOOK</div><h2>Explore your insight</h2></div>
                        <button type="button" class="dash-close" @click="$el.closest('dialog').close()" aria-label="Close insight">×</button>
                    </div>
                    @include('partials.dashboard-filters', ['nativeSelects' => true])
                    @include('partials.dashboard-chart', ['nativeSelects' => true])
                </dialog>

                {{-- Recent records --}}
                <section class="card recent-card">
                    <div class="card-heading">
                        <div><h2>Recent records</h2><p class="muted">Latest workspace updates matching your filters</p></div>
                        <span class="small-pill"><span x-text="data.recent.length"></span> latest</span>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th>RECORD</th><th>MODULE</th><th>DATE</th><th>CREATED BY</th><th>VISIBILITY</th><th>STATUS</th><th class="text-right">AMOUNT</th></tr></thead>
                            <tbody>
                                <template x-for="record in data.recent" :key="record.url">
                                    <tr>
                                        <td><a class="record-name" :href="record.url" x-text="record.name"></a><small class="table-subtext" x-text="record.reference"></small></td>
                                        <td x-text="record.module"></td>
                                        <td x-text="record.date"></td>
                                        <td x-text="record.creator"></td>
                                        <td><span class="visibility-pill" x-text="record.group"></span></td>
                                        <td><span class="status" :class="(record.status || '').toLowerCase()" x-text="record.status || '—'"></span></td>
                                        <td class="amount" x-text="format(record.amount, true)"></td>
                                    </tr>
                                </template>
                                <tr x-show="!data.recent.length"><td colspan="7"><div class="empty-state"><span class="empty-icon"><x-sld-icon name="file" /></span><strong>No matching workspace updates</strong><p>Your latest records will appear here. Adjust your filters to explore more.</p></div></td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            @include('partials.dashboard-bihar-map')
        </div>
    </div>
</x-layouts::app>