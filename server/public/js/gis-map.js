window.EmoraGisMap = (function () {
  let map = null;
  let puCluster = null;
  let wardCluster = null;
  let incidentCluster = null;
  let allWardsCatalog = [];

  function esc(v) {
    return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function makeBlinkIcon(className, size, inlineColor) {
    const style = inlineColor ? ` style="background-color:${inlineColor};"` : '';
    return L.divIcon({
      className: 'emora-blink-icon',
      iconSize: [size, size],
      iconAnchor: [size / 2, size / 2],
      html: `<span class="emora-blink-dot ${className}"${style}></span>`,
    });
  }

  function populateWardOptions(wards, lgaSelect, wardSelect) {
    const selectedLga = lgaSelect.value;
    const filtered = selectedLga ? wards.filter((w) => String(w.lga_id) === String(selectedLga)) : wards;
    const prev = wardSelect.value;
    wardSelect.innerHTML = `<option value="">All Wards (${filtered.length})</option>`;
    filtered.forEach((w) => {
      const opt = document.createElement('option');
      opt.value = w.id;
      opt.textContent = selectedLga ? `${w.name} (${w.code})` : `${w.lga_name} — ${w.name}`;
      if (String(w.id) === String(prev)) opt.selected = true;
      wardSelect.appendChild(opt);
    });
  }

  async function init(containerId) {
    if (typeof L === 'undefined') return;
    const container = document.getElementById(containerId);
    if (!container) return;

    if (map) {
      map.invalidateSize();
      await loadData();
      return;
    }

    map = L.map(containerId).setView([12.2280, 9.5616], 8);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 18,
      attribution: '&copy; OpenStreetMap contributors | E-Mora APC Control Room GIS',
    }).addTo(map);

    puCluster = L.markerClusterGroup({ chunkedLoading: true, chunkInterval: 100, chunkDelay: 25, maxClusterRadius: 48, showCoverageOnHover: false });
    wardCluster = L.markerClusterGroup({ chunkedLoading: true, maxClusterRadius: 42, showCoverageOnHover: false });
    incidentCluster = L.markerClusterGroup({ maxClusterRadius: 35, showCoverageOnHover: false });

    map.addLayer(puCluster);
    map.addLayer(wardCluster);
    map.addLayer(incidentCluster);

    const lgaSelect = document.getElementById('gis-lga-filter');
    const wardSelect = document.getElementById('gis-ward-filter');
    const sevSelect = document.getElementById('gis-severity-filter');
    const toggleBlink = document.getElementById('toggle-blink');
    const togglePus = document.getElementById('toggle-pus');
    const toggleWards = document.getElementById('toggle-wards');
    const toggleIncidents = document.getElementById('toggle-incidents');

    function syncVisibility() {
      togglePus.checked ? map.addLayer(puCluster) : map.removeLayer(puCluster);
      toggleWards.checked ? map.addLayer(wardCluster) : map.removeLayer(wardCluster);
      toggleIncidents.checked ? map.addLayer(incidentCluster) : map.removeLayer(incidentCluster);
      container.parentElement.classList.toggle('emora-blink-paused', !toggleBlink.checked);
    }

    lgaSelect?.addEventListener('change', () => populateWardOptions(allWardsCatalog, lgaSelect, wardSelect));
    toggleBlink?.addEventListener('change', syncVisibility);
    togglePus?.addEventListener('change', syncVisibility);
    toggleWards?.addEventListener('change', syncVisibility);
    toggleIncidents?.addEventListener('change', syncVisibility);
    document.getElementById('gis-refresh-btn')?.addEventListener('click', () => loadData());

    syncVisibility();
    await loadData(true);
  }

  async function loadData(initialLoad = false) {
    const lgaSelect = document.getElementById('gis-lga-filter');
    const wardSelect = document.getElementById('gis-ward-filter');
    const sevSelect = document.getElementById('gis-severity-filter');
    const pillEl = document.getElementById('gis-coverage-pill');
    const tierEl = document.getElementById('gis-precision-badge');

    const lga = lgaSelect?.value || '';
    const ward = wardSelect?.value || '';
    const sev = sevSelect?.value || '';

    const geoParams = new URLSearchParams();
    if (lga) geoParams.set('lga_id', lga);
    if (ward) geoParams.set('ward_id', ward);
    const incParams = new URLSearchParams(geoParams);
    if (sev) incParams.set('severity', sev);

    const [geoRes, incRes] = await Promise.all([
      fetch(`/api/v1/gis/geography?${geoParams}`, { headers: { Accept: 'application/json' } }),
      fetch(`/api/v1/gis/geojson?${incParams}`, { headers: { Accept: 'application/json' } }),
    ]);

    if (geoRes.ok) {
      const gData = (await geoRes.json()).data || {};
      const summary = gData.summary || { lgas: 0, wards: 0, polling_units: 0 };
      if (tierEl) tierEl.textContent = `Coordinate Tier: ${String(gData.precision_tier || 'none').toUpperCase().replace(/_/g, ' ')}`;
      if (pillEl) pillEl.textContent = `${summary.lgas.toLocaleString()} LGAs • ${summary.wards.toLocaleString()} Wards • ${summary.polling_units.toLocaleString()} Polling Units`;

      if (initialLoad && lgaSelect && Array.isArray(gData.lgas)) {
        lgaSelect.innerHTML = `<option value="">All Scoped LGAs (${gData.lgas.length})</option>` +
          gData.lgas.map((l) => `<option value="${l.id}">${esc(l.name)}</option>`).join('');
      }
      if (!lga && !ward && Array.isArray(gData.wards) && gData.wards.length > 0) {
        allWardsCatalog = gData.wards;
        if (wardSelect) populateWardOptions(allWardsCatalog, lgaSelect, wardSelect);
      }

      wardCluster.clearLayers();
      const wardMarkers = [];
      (gData.wards || []).forEach((w) => {
        if (w.lat == null || w.lng == null) return;
        const m = L.marker([w.lat, w.lng], { icon: makeBlinkIcon('emora-dot-ward', 12) });
        m.bindPopup(`<strong>Ward: ${esc(w.name)}</strong><br>Code: ${esc(w.code)}<br>LGA: ${esc(w.lga_name)}<br>Status: ${esc(w.status)}`);
        wardMarkers.push(m);
      });
      if (wardMarkers.length) wardCluster.addLayers(wardMarkers);

      puCluster.clearLayers();
      const puMarkers = [];
      (gData.polling_units || []).forEach((pu) => {
        if (pu.lat == null || pu.lng == null) return;
        const cls = pu.status === 'source_verified' ? 'emora-dot-pu' : 'emora-dot-pu-unverified';
        const m = L.marker([pu.lat, pu.lng], { icon: makeBlinkIcon(cls, 10) });
        m.bindPopup(`<strong>PU: ${esc(pu.name)}</strong><br>Code: ${esc(pu.code)}<br>Ward: ${esc(pu.ward_name)}<br>LGA: ${esc(pu.lga_name)}<br>Status: ${esc(pu.status)}`);
        puMarkers.push(m);
      });
      if (puMarkers.length) puCluster.addLayers(puMarkers);

      if ((lga || ward) && (puMarkers.length || wardMarkers.length)) {
        const bounds = L.latLngBounds([]);
        puMarkers.forEach((m) => bounds.extend(m.getLatLng()));
        wardMarkers.forEach((m) => bounds.extend(m.getLatLng()));
        if (bounds.isValid()) map.fitBounds(bounds, { padding: [30, 30], maxZoom: 13 });
      }
    }

    if (incRes.ok) {
      const incData = (await incRes.json()).data || {};
      const sevColors = { critical: '#E62B34', high: '#885623', medium: '#5DC4E7', low: '#3BA656' };
      incidentCluster.clearLayers();
      (incData.features || []).forEach((f) => {
        const [lng, lat] = f.geometry.coordinates;
        const p = f.properties || {};
        const isSos = Boolean(p.is_emergency_sos);
        const m = L.marker([lat, lng], {
          icon: makeBlinkIcon(isSos ? 'emora-dot-sos' : 'emora-dot-incident', isSos ? 18 : 14, isSos ? '#E62B34' : (sevColors[p.severity] || '#E62B34')),
        });
        const sosHeader = isSos ? `<div style="color:#E62B34;font-weight:900;">EMERGENCY SOS (${esc(p.emergency_status || 'active').toUpperCase()})</div>` : '';
        const popup = p.reference_code
          ? `${sosHeader}<strong>${esc(p.reference_code)}</strong><br>${esc(p.category)}<br>Severity: ${esc(p.severity)}<br>LGA: ${esc(p.lga_name)}${p.polling_unit_name ? `<br>PU: ${esc(p.polling_unit_name)}` : ''}`
          : `<strong>${esc(p.lga_name)}</strong><br>Incidents: ${esc(p.incident_count)}`;
        m.bindPopup(popup);
        incidentCluster.addLayer(m);
      });
    }
  }

  return { init, loadData };
})();
