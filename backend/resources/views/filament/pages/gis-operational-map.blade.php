@php($summary = $this->getGeographySummary())
<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-xl border border-emerald-200 bg-white p-4 shadow-sm dark:border-emerald-900 dark:bg-gray-900">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-bold text-white" style="background-color:#008751;">
                            Coordinate Tier: {{ strtoupper(str_replace('_', ' ', $this->getPrecisionTier())) }}
                        </span>
                        <span id="gis-coverage-pill" class="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
                            {{ number_format($summary['lgas']) }} LGAs &bull; {{ number_format($summary['wards']) }} Wards &bull; {{ number_format($summary['polling_units']) }} Polling Units
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        Internal Party Observation Data — Precise GPS coordinates are automatically masked for roles without operational need.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <select id="gis-lga-filter" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-800">
                        <option value="">All Scoped LGAs ({{ $summary['lgas'] }})</option>
                        @foreach($this->getLgas() as $lga)
                            <option value="{{ $lga->id }}">{{ $lga->name }}</option>
                        @endforeach
                    </select>
                    <select id="gis-ward-filter" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-800">
                        <option value="">All Wards ({{ $summary['wards'] }})</option>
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

            <div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-3 text-xs dark:border-gray-800">
                <div class="flex flex-wrap items-center gap-4">
                    <label class="inline-flex cursor-pointer items-center gap-1.5 font-medium text-gray-700 dark:text-gray-300">
                        <input type="checkbox" id="toggle-blink" checked class="rounded border-gray-300 text-emerald-600">
                        Blinking Dots
                    </label>
                    <label class="inline-flex cursor-pointer items-center gap-1.5 font-medium text-gray-700 dark:text-gray-300">
                        <input type="checkbox" id="toggle-pus" checked class="rounded border-gray-300 text-emerald-600">
                        Polling Units
                    </label>
                    <label class="inline-flex cursor-pointer items-center gap-1.5 font-medium text-gray-700 dark:text-gray-300">
                        <input type="checkbox" id="toggle-wards" checked class="rounded border-gray-300 text-emerald-600">
                        Wards
                    </label>
                    <label class="inline-flex cursor-pointer items-center gap-1.5 font-medium text-gray-700 dark:text-gray-300">
                        <input type="checkbox" id="toggle-incidents" checked class="rounded border-gray-300 text-emerald-600">
                        Incidents
                    </label>
                </div>
                <div class="flex flex-wrap items-center gap-4 text-gray-600 dark:text-gray-300">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="emora-legend-dot" style="background-color:#10B981;"></span> Verified Polling Unit
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="emora-legend-dot" style="background-color:#B4821E;"></span> Estimated Polling Unit
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="emora-legend-dot" style="background-color:#008751;"></span> Ward Center
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="emora-legend-dot" style="background-color:#DC2626;"></span> Incident Alert
                    </span>
                </div>
            </div>
        </div>

        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900">
            <div id="emora-gis-map" style="height:560px;width:100%;"></div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900">
            <h3 class="mb-3 text-base font-bold text-gray-900 dark:text-white">
                Coverage Gaps — Sample Wards Without Observer Reports ({{ $this->getCoverageGapWards()->count() }} shown)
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

    <style>
        @keyframes emora-blink {
            0%, 100% {
                transform: scale(0.9);
                opacity: 1;
                box-shadow: 0 0 0 0 rgba(0, 135, 81, 0.72);
            }
            50% {
                transform: scale(1.3);
                opacity: 0.45;
                box-shadow: 0 0 0 8px rgba(0, 135, 81, 0);
            }
        }
        @keyframes emora-blink-incident {
            0%, 100% {
                transform: scale(0.95);
                opacity: 1;
                box-shadow: 0 0 0 0 rgba(220, 38, 38, 0.8);
            }
            50% {
                transform: scale(1.4);
                opacity: 0.55;
                box-shadow: 0 0 0 10px rgba(220, 38, 38, 0);
            }
        }
        .emora-blink-icon {
            background: transparent;
            border: 0;
        }
        .emora-blink-dot {
            display: block;
            width: 100%;
            height: 100%;
            border-radius: 9999px;
            border: 2px solid #ffffff;
            animation: emora-blink 1.6s ease-in-out infinite;
        }
        .emora-dot-pu {
            background-color: #10B981;
        }
        .emora-dot-pu-unverified {
            background-color: #B4821E;
        }
        .emora-dot-ward {
            background-color: #008751;
        }
        .emora-dot-incident {
            background-color: #DC2626;
            animation-name: emora-blink-incident;
            animation-duration: 1.15s;
        }
        .emora-dot-sos {
            background-color: #DC2626;
            border: 3px solid #FCD34D;
            animation-name: emora-blink-incident;
            animation-duration: 0.65s;
        }
        .emora-legend-dot {
            display: inline-block;
            width: 10px;
            height: 10px;
            border-radius: 9999px;
            border: 1.5px solid #ffffff;
            box-shadow: 0 0 0 1px rgba(15, 23, 42, 0.2);
            animation: emora-blink 1.8s ease-in-out infinite;
        }
        .emora-blink-paused .emora-blink-dot,
        .emora-blink-paused .emora-legend-dot {
            animation: none !important;
            opacity: 0.95;
            transform: none;
        }
    </style>

    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css" />
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof L === 'undefined') return;

            const mapEl = document.getElementById('emora-gis-map');
            const map = L.map('emora-gis-map').setView([12.2280, 9.5616], 8);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 18,
                attribution: '&copy; OpenStreetMap contributors | E-Mora Non-Official GIS'
            }).addTo(map);

            const puCluster = L.markerClusterGroup({
                chunkedLoading: true,
                chunkInterval: 100,
                chunkDelay: 25,
                maxClusterRadius: 48,
                spiderfyOnMaxZoom: true,
                showCoverageOnHover: false
            });
            const wardCluster = L.markerClusterGroup({
                chunkedLoading: true,
                maxClusterRadius: 42,
                showCoverageOnHover: false
            });
            const incidentCluster = L.markerClusterGroup({
                maxClusterRadius: 35,
                showCoverageOnHover: false
            });

            map.addLayer(puCluster);
            map.addLayer(wardCluster);
            map.addLayer(incidentCluster);

            const lgaSelect = document.getElementById('gis-lga-filter');
            const wardSelect = document.getElementById('gis-ward-filter');
            const sevSelect = document.getElementById('gis-severity-filter');
            const pillEl = document.getElementById('gis-coverage-pill');
            const toggleBlink = document.getElementById('toggle-blink');
            const togglePus = document.getElementById('toggle-pus');
            const toggleWards = document.getElementById('toggle-wards');
            const toggleIncidents = document.getElementById('toggle-incidents');

            const severityColor = { critical: '#DC2626', high: '#B4821E', medium: '#008751', low: '#047857' };
            let allWardsCatalog = [];

            function esc(value) {
                return String(value ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
            }

            function makeBlinkIcon(className, size, inlineColor) {
                const style = inlineColor ? ` style="background-color:${inlineColor};"` : '';
                return L.divIcon({
                    className: 'emora-blink-icon',
                    iconSize: [size, size],
                    iconAnchor: [size / 2, size / 2],
                    html: `<span class="emora-blink-dot ${className}"${style}></span>`
                });
            }

            function populateWardOptions(wards, preserveWardId) {
                const selectedLga = lgaSelect.value;
                const filtered = selectedLga
                    ? wards.filter(w => String(w.lga_id) === String(selectedLga))
                    : wards;
                const prev = preserveWardId !== undefined ? String(preserveWardId) : String(wardSelect.value);
                wardSelect.innerHTML = `<option value="">All Wards (${filtered.length})</option>`;
                filtered.forEach(w => {
                    const opt = document.createElement('option');
                    opt.value = w.id;
                    opt.textContent = selectedLga ? `${w.name} (${w.code})` : `${w.lga_name} — ${w.name}`;
                    if (String(w.id) === prev) opt.selected = true;
                    wardSelect.appendChild(opt);
                });
            }

            async function loadMapData() {
                const lga = lgaSelect.value;
                const ward = wardSelect.value;
                const sev = sevSelect.value;

                const geoParams = new URLSearchParams();
                if (lga) geoParams.set('lga_id', lga);
                if (ward) geoParams.set('ward_id', ward);

                const incParams = new URLSearchParams(geoParams);
                if (sev) incParams.set('severity', sev);

                const [geoRes, incRes] = await Promise.all([
                    fetch('{{ route('admin.gis.geography') }}?' + geoParams.toString(), { headers: { 'Accept': 'application/json' } }),
                    fetch('{{ route('admin.gis.data') }}?' + incParams.toString(), { headers: { 'Accept': 'application/json' } })
                ]);

                if (geoRes.ok) {
                    const geoPayload = await geoRes.json();
                    const gData = geoPayload.data || {};
                    const summary = gData.summary || { lgas: 0, wards: 0, polling_units: 0 };

                    pillEl.textContent = `${Number(summary.lgas).toLocaleString()} LGAs \u2022 ${Number(summary.wards).toLocaleString()} Wards \u2022 ${Number(summary.polling_units).toLocaleString()} Polling Units`;

                    if (!lga && !ward && Array.isArray(gData.wards) && gData.wards.length > 0) {
                        allWardsCatalog = gData.wards;
                        populateWardOptions(allWardsCatalog, ward);
                    }

                    wardCluster.clearLayers();
                    const wardMarkers = [];
                    (gData.wards || []).forEach(w => {
                        if (w.lat === null || w.lng === null) return;
                        const marker = L.marker([w.lat, w.lng], {
                            icon: makeBlinkIcon('emora-dot-ward', 12)
                        });
                        marker.bindPopup(
                            `<strong>Ward: ${esc(w.name)}</strong><br>Code: ${esc(w.code)}<br>LGA: ${esc(w.lga_name)}<br>Status: ${esc(w.status)}<br><em>Internal E-Mora Reference</em>`
                        );
                        wardMarkers.push(marker);
                    });
                    if (wardMarkers.length) wardCluster.addLayers(wardMarkers);

                    puCluster.clearLayers();
                    const puMarkers = [];
                    (gData.polling_units || []).forEach(pu => {
                        if (pu.lat === null || pu.lng === null) return;
                        const cls = pu.status === 'source_verified' ? 'emora-dot-pu' : 'emora-dot-pu-unverified';
                        const marker = L.marker([pu.lat, pu.lng], {
                            icon: makeBlinkIcon(cls, 10)
                        });
                        marker.bindPopup(
                            `<strong>PU: ${esc(pu.name)}</strong><br>Code: ${esc(pu.code)}<br>Ward: ${esc(pu.ward_name)}<br>LGA: ${esc(pu.lga_name)}<br>Source Status: ${esc(pu.status)}`
                        );
                        puMarkers.push(marker);
                    });
                    if (puMarkers.length) puCluster.addLayers(puMarkers);

                    if (lga || ward) {
                        const targetBounds = L.latLngBounds([]);
                        puMarkers.forEach(m => targetBounds.extend(m.getLatLng()));
                        wardMarkers.forEach(m => targetBounds.extend(m.getLatLng()));
                        if (targetBounds.isValid()) {
                            map.fitBounds(targetBounds, { padding: [30, 30], maxZoom: 13 });
                        }
                    }
                }

                if (incRes.ok) {
                    const incPayload = await incRes.json();
                    incidentCluster.clearLayers();
                    (incPayload.data?.features || []).forEach(feature => {
                        const coords = feature.geometry.coordinates;
                        const props = feature.properties || {};
                        const isSos = Boolean(props.is_emergency_sos);
                        const color = isSos ? '#DC2626' : (severityColor[props.severity] || '#DC2626');
                        const marker = L.marker([coords[1], coords[0]], {
                            icon: makeBlinkIcon(isSos ? 'emora-dot-sos' : 'emora-dot-incident', isSos ? 18 : 14, color)
                        });

                        const sosHeader = isSos
                            ? `<div style="color:#DC2626;font-weight:900;">EMERGENCY SOS (${esc(props.emergency_status || 'active').toUpperCase()})</div>`
                            : '';
                        const puLine = props.polling_unit_name ? `<br>PU: ${esc(props.polling_unit_name)}` : '';
                        const popup = props.reference_code
                            ? `${sosHeader}<strong>${esc(props.reference_code)}</strong><br>${esc(props.category)}<br>Severity: ${esc(props.severity)}<br>Status: ${esc(props.verification_status)}<br>LGA: ${esc(props.lga_name)}${puLine}<br><em>Precision: ${esc(props.coordinate_precision)}</em>`
                            : `<strong>${esc(props.lga_name || 'LGA')}</strong><br>Incidents: ${esc(props.incident_count)}<br><em>Precision: ${esc(props.coordinate_precision)}</em>`;

                        marker.bindPopup(popup);
                        incidentCluster.addLayer(marker);
                    });
                }
            }

            function syncLayerVisibility() {
                togglePus.checked ? map.addLayer(puCluster) : map.removeLayer(puCluster);
                toggleWards.checked ? map.addLayer(wardCluster) : map.removeLayer(wardCluster);
                toggleIncidents.checked ? map.addLayer(incidentCluster) : map.removeLayer(incidentCluster);
                mapEl.parentElement.parentElement.classList.toggle('emora-blink-paused', !toggleBlink.checked);
            }

            lgaSelect.addEventListener('change', function () {
                if (allWardsCatalog.length) {
                    populateWardOptions(allWardsCatalog, '');
                }
            });
            toggleBlink.addEventListener('change', syncLayerVisibility);
            togglePus.addEventListener('change', syncLayerVisibility);
            toggleWards.addEventListener('change', syncLayerVisibility);
            toggleIncidents.addEventListener('change', syncLayerVisibility);
            document.getElementById('gis-refresh-btn').addEventListener('click', loadMapData);

            syncLayerVisibility();
            loadMapData();
        });
    </script>
</x-filament-panels::page>
