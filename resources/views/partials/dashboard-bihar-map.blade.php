<aside class="dash-territory-column">
    <section class="card bihar-map-card">
        <div class="bihar-map-heading"><div><div class="eyebrow">YOUR NETWORK, ON THE MAP</div><h2>Bihar territory intelligence<span>.</span></h2><p class="muted">District → RTO group → party → complete business view</p></div><span class="bihar-state-badge">BR<br><small>BIHAR</small></span></div>
        <div class="bihar-map-summary"><div><strong x-text="format(data.territories.total, false)"></strong><span>mapped parties</span></div><div><strong>38</strong><span>districts covered</span></div><div><strong x-text="Object.values(data.territories.counts).filter(count => count > 0).length"></strong><span>active territories</span></div></div>
        <div class="bihar-map-controls"><span><i></i>Party count by RTO group</span><div><button type="button" @click="mapZoom = Math.max(1, mapZoom - .25)" :disabled="mapZoom <= 1" aria-label="Zoom out Bihar map">−</button><button type="button" @click="mapZoom = 1" aria-label="Reset map zoom" x-text="Math.round(mapZoom * 100) + '%'"></button><button type="button" @click="mapZoom = Math.min(3, mapZoom + .25)" :disabled="mapZoom >= 3" aria-label="Zoom in Bihar map">+</button></div></div>
        <div class="bihar-map-pan" tabindex="0" aria-label="Bihar district map. Zoom in and scroll to explore.">
            <svg class="bihar-map" viewBox="{{ $biharMap['viewBox'] }}" :style="{ width: (mapZoom * 100) + '%' }" role="group" aria-label="Bihar districts and RTO party counts">
                <defs><filter id="bihar-shadow"><feDropShadow dx="0" dy="8" stdDeviation="10" flood-color="#6150ad" flood-opacity=".12" /></filter></defs>
                <g class="bihar-district-shapes">
                    @foreach($biharMap['districts'] as $district)
                        <g class="bihar-district" role="button" tabindex="0" :class="{ 'has-parties': data.territories.counts['{{ $district['code'] }}'] > 0 }" :aria-label="'{{ $district['name'] }}, {{ $district['code'] }}, ' + data.territories.counts['{{ $district['code'] }}'] + ' parties. Explore territory.'" @click="openTerritory('{{ $district['code'] }}', '{{ $district['name'] }}')" @keydown.enter.prevent="openTerritory('{{ $district['code'] }}', '{{ $district['name'] }}')" @keydown.space.prevent="openTerritory('{{ $district['code'] }}', '{{ $district['name'] }}')" @mouseenter="mapHover = '{{ $district['name'] }} · {{ $district['code'] }}'" @focus="mapHover = '{{ $district['name'] }} · {{ $district['code'] }}'">
                            <title x-text="'{{ $district['name'] }} · {{ $district['code'] }} · ' + data.territories.counts['{{ $district['code'] }}'] + ' parties'"></title>
                            <path d="{{ $district['path'] }}" />
                        </g>
                    @endforeach
                </g>
                <g class="bihar-map-labels" aria-hidden="true">
                    @foreach($biharMap['districts'] as $district)
                        <text x="{{ $district['x'] }}" y="{{ $district['y'] - 3 }}" text-anchor="middle" :class="{ 'has-parties': data.territories.counts['{{ $district['code'] }}'] > 0 }"><tspan class="bihar-rto-code">{{ $district['code'] }}</tspan><tspan x="{{ $district['x'] }}" dy="12" class="bihar-party-count" x-text="data.territories.counts['{{ $district['code'] }}'] + ' parties'"></tspan></text>
                    @endforeach
                </g>
            </svg>
        </div>
        <div class="bihar-map-hint"><span x-text="mapHover || 'Select any district to explore its parties'"></span><span>Click a region ↗</span></div>
        <div class="bihar-unmapped" x-show="data.territories.unmapped > 0"><strong x-text="data.territories.unmapped"></strong> visible parties have no recognized Bihar RTO group. Assign a group such as BR01 to place them on this map.</div>
        <div class="bihar-directory-heading"><h3>All district territories</h3><label><span class="sr-only">Find district or RTO code</span><input type="search" x-model="mapSearch" placeholder="Find district or RTO code…" maxlength="80"></label></div>
        <div class="bihar-territory-list">
            @foreach($biharMap['districts'] as $district)
                <button type="button" x-show="@js(strtolower($district['name'].' '.$district['code'])).includes(mapSearch.trim().toLowerCase())" @click="openTerritory('{{ $district['code'] }}', '{{ $district['name'] }}')"><span class="bihar-code-pill">{{ $district['code'] }}</span><span>{{ $district['name'] }}</span><strong x-text="data.territories.counts['{{ $district['code'] }}']"></strong><span aria-hidden="true">↗</span></button>
            @endforeach
        </div>
        <p class="bihar-map-footnote">Counts reflect visible parties linked to RTO-coded party groups. Date and item filters apply to activity in the detail view. Boundaries for business visualization.</p>
        <p class="bihar-attribution">Map adapted from <a href="{{ $biharMap['source'] }}" target="_blank" rel="noopener noreferrer">Guneet Narula / DataMeet</a> · MIT. Codes: <a href="{{ $biharMap['rtoSource'] }}" target="_blank" rel="noopener noreferrer">Bihar Transport Department</a>.</p>
    </section>
    <dialog class="dash-modal territory-modal" aria-label="RTO territory and party business details" x-data="territoryExplorer(@js(route('dashboard.territory')), @js(\App\PartyTerritoryAnalytics::METRICS))" @territory-detail.window="open($event.detail)" @click="if ($event.target === $el) $el.close()" @close="requestVersion++; loading = false">
        <div class="dash-modal-top"><div><div class="eyebrow">TERRITORY COMMAND CENTER</div><h2><span class="bihar-code-pill" x-text="filters.rto"></span> <span x-text="territoryName"></span></h2><p class="muted">Party inventory, activation and financial insights in one place.</p></div><button type="button" class="dash-close" @click="$el.closest('dialog').close()" aria-label="Close territory">×</button></div>
        @include('partials.dashboard-filters', ['nativeSelects' => true, 'territoryFilters' => true])
        <div class="territory-summary"><template x-for="card in data.cards" :key="card.key"><button type="button" :class="{ 'is-active': data.metric === card.key }" @click="selectMetric(card.key)"><span x-text="card.label"></span><strong x-text="card.value === null ? 'Restricted' : format(card.value, card.money)"></strong><small x-text="card.caption"></small></button></template></div>
        <section class="territory-party-directory"><div class="dash-section-heading"><div><h3>Parties in this territory <span class="small-pill" x-text="data.partyTotal"></span></h3><p class="muted">Select a party to see its full stock and activity.</p></div><button type="button" class="dash-button dash-secondary" x-show="filters.party_id" @click="selectParty(null)">All RTO parties</button></div>
            <div class="table-wrap"><table><thead><tr><th>PARTY / LOCATION</th><th>STOCK</th><th>ACTIVATIONS</th><th>SALES</th><th>PAYMENT IN</th><th>TOTAL DUES</th><th></th></tr></thead><tbody><template x-for="party in data.parties" :key="party.id"><tr :class="{ 'territory-selected-party': Number(filters.party_id) === party.id }"><td><button type="button" class="record-name" @click="selectParty(party.id)" x-text="party.name"></button><small class="table-subtext" x-text="[party.city, party.district].filter(Boolean).join(', ')"></small></td><template x-for="key in ['stocks', 'activations', 'sales', 'payments', 'dues']" :key="key"><td x-text="party.stats[key] === null ? 'Restricted' : format(party.stats[key], !['stocks', 'activations'].includes(key))"></td></template><td><button type="button" class="text-link" @click="selectParty(party.id)" :aria-label="'Explore ' + party.name">Explore ↗</button></td></tr></template><tr x-show="!data.parties.length"><td colspan="7"><div class="empty-state compact"><strong>No matching parties</strong><p>There are no accessible parties in this RTO group for the selected filters.</p></div></td></tr></tbody></table></div>
            <div class="dash-pagination"><span><span x-text="data.partyTotal"></span> parties · Page <span x-text="data.partyPage"></span> of <span x-text="data.partyLastPage"></span></span><div><button type="button" class="dash-button dash-secondary" :disabled="loading || data.partyPage <= 1" @click="partyPage(data.partyPage - 1)">Previous parties</button><button type="button" class="dash-button dash-secondary" :disabled="loading || data.partyPage >= data.partyLastPage" @click="partyPage(data.partyPage + 1)">Next parties</button></div></div>
        </section>
        <p class="territory-accounting-note">Stock shows currently held serialized units, including reserved units, filtered by receipt date. Sales and dues cover posted invoices billed to the selected parties; item filters select whole matching invoices. Payment-in uses receipt dates. Dues include opening balances and current invoice balances after payments and returns; a negative balance is credit. Undated opening entries use the party record date. Item filters exclude unallocated opening balances.</p>
        @include('partials.dashboard-chart', ['nativeSelects' => true, 'territoryFilters' => true])
        <p class="territory-accounting-note" x-show="selectedCard.allowed === false">Your role does not allow viewing this metric. Other authorized territory insights remain available.</p>
    </dialog>
</aside>
