<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-xl border border-emerald-200 bg-white p-4 shadow-sm dark:border-emerald-900 dark:bg-gray-900">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-bold text-white" style="background-color:#008751;">
                        Coordinate Tier: {{ strtoupper(str_replace('_', ' ', $this->getPrecisionTier())) }}
                    </span>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        Internal Party Observation Data — Precise GPS coordinates are automatically masked for roles without operational need.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <select id="gis-lga-filter" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-800">
                        <option value="">All Scoped LGAs</option>
                        @foreach($this->getLgas() as $lga)
                            <option value="{{ $lga->id }}">{{ $lga->name }}</option>
                        @endforeach
                    </select>
                    <select id="gis-severity-filter" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-800">
                        <option value="">All Severities</option>
                        <option value="critical">Critical</option>
                        <option value="high">High</option>
                        <option value="medium">Medium</option>
                        <option value="low">Low</option>
                    </select>
                    <button type="button" id="gis-refresh-btn" class="rounded-lg px-4 py-1.5 text-sm font-semibold text-white" style="background-color:#008751;">
                        Apply Filters
                    </button>
                </div>
            </div>
        </div>

        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900">
            <div id="emora-gis-map" style="height:460px;width:100%;"></div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900">
            <h3 class="mb-3 text-base font-bold text-gray-900 dark:text-white">
                Coverage Gaps — Wards Without Observer Reports ({{ $this->getCoverageGapWards()->count() }})
            </h3>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b text-xs uppercase text-gray-500">
                        <tr>
                            <th class="py-2 pr-4">LGA</th>
                            <th class="py-2 pr-4">Ward Code</th>
                            <th class="py-2 pr-4">Ward Name</th>
                            <th class="py-2">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y dark:divide-gray-800">
                        @forelse($this->getCoverageGapWards() as $ward)
                            <tr>
                                <td class="py-2 pr-4">{{ $ward->lga?->name }}</td>
                                <td class="py-2 pr-4 font-mono text-xs">{{ $ward->code }}</td>
                                <td class="py-2 pr-4">{{ $ward->name }}</td>
                                <td class="py-2"><span class="rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">No Reports Yet</span></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="py-3 text-center text-emerald-700">All scoped wards have at least one observation report.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css" />
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof L === 'undefined') return;
            const map = L.map('emora-gis-map').setView([6.5244, 3.3792], 11);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 18,
                attribution: '&copy; OpenStreetMap contributors | E-Mora Non-Official GIS'
            }).addTo(map);

            const clusterGroup = L.markerClusterGroup();
            map.addLayer(clusterGroup);

            const severityColor = { critical: '#DC2626', high: '#B4821E', medium: '#008751', low: '#047857' };

            async function loadGeoJson() {
                const lga = document.getElementById('gis-lga-filter').value;
                const sev = document.getElementById('gis-severity-filter').value;
                const params = new URLSearchParams();
                if (lga) params.set('lga_id', lga);
                if (sev) params.set('severity', sev);

                const res = await fetch('{{ route('admin.gis.data') }}?' + params.toString(), {
                    headers: { 'Accept': 'application/json' }
                });
                if (!res.ok) return;
                const payload = await res.json();
                clusterGroup.clearLayers();

                (payload.data.features || []).forEach(function (feature) {
                    const coords = feature.geometry.coordinates;
                    const props = feature.properties || {};
                    const color = severityColor[props.severity] || '#008751';
                    const marker = L.circleMarker([coords[1], coords[0]], {
                        radius: 9,
                        fillColor: color,
                        color: '#ffffff',
                        weight: 2,
                        fillOpacity: 0.9
                    });

                    const popup = props.reference_code
                        ? `<strong>${props.reference_code}</strong><br>${props.category || ''}<br>Severity: ${props.severity}<br>Status: ${props.verification_status}<br>LGA: ${props.lga_name || ''}<br><em>Precision: ${props.coordinate_precision}</em>`
                        : `<strong>${props.lga_name || 'LGA'}</strong><br>Incidents: ${props.incident_count}<br><em>Precision: ${props.coordinate_precision}</em>`;

                    marker.bindPopup(popup);
                    clusterGroup.addLayer(marker);
                });
            }

            document.getElementById('gis-refresh-btn').addEventListener('click', loadGeoJson);
            loadGeoJson();
        });
    </script>
</x-filament-panels::page>
