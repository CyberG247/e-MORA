window.EmoraGisMap = (function () {
  const JIGAWA_CENTER = { lat: 12.2280, lng: 9.5616 };

  let engine = 'leaflet'; // 'leaflet' | 'google'
  let currentMapType = 'roadmap'; // 'roadmap' | 'satellite' | 'hybrid' | 'terrain'
  let map = null;
  let gMap = null;
  let gInfoWindow = null;

  // Leaflet layers
  let baseLayers = {};
  let jigawaMaskLayer = null;
  let lgaPolygonLayer = null;
  let puCluster = null;
  let wardCluster = null;
  let incidentCluster = null;
  let jigawaBounds = null;

  // Google native overlays
  let gStateBorder = null;
  let gWorldMask = null;
  let gMarkers = [];
  let gBlinkOverlayClass = null;

  // Shared catalogs & UI handles
  let allWardsCatalog = [];
  let searchIndex = [];
  let uiWired = false;
  let stageEl = null;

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

  function buildWorldMaskGeoJson(stateFeature) {
    const worldRing = [
      [-180, -90],
      [-180, 90],
      [180, 90],
      [180, -90],
      [-180, -90],
    ];
    const holes = [];
    const geom = stateFeature?.geometry;
    if (geom?.type === 'Polygon' && Array.isArray(geom.coordinates?.[0])) {
      holes.push(geom.coordinates[0]);
    } else if (geom?.type === 'MultiPolygon' && Array.isArray(geom.coordinates)) {
      geom.coordinates.forEach((poly) => {
        if (Array.isArray(poly?.[0])) holes.push(poly[0]);
      });
    }
    return {
      type: 'Feature',
      geometry: { type: 'Polygon', coordinates: [worldRing, ...holes] },
    };
  }

  function directionsBtnHtml(lat, lng, label) {
    const url = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(`${lat},${lng}`)}`;
    return `<a href="${url}" target="_blank" rel="noopener noreferrer" class="emora-gm-directions-btn">
      <svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor"><path d="M21.71 11.29l-9-9a1 1 0 0 0-1.42 0l-9 9a1 1 0 0 0 0 1.42l9 9a1 1 0 0 0 1.42 0l9-9a1 1 0 0 0 0-1.42zM14 14.5V12h-4v3H8v-4a1 1 0 0 1 1-1h5V7.5l3.5 3.5-3.5 3.5z"/></svg>
      Directions in Google Maps${label ? ` (${esc(label)})` : ''}
    </a>`;
  }

  function buildPopupHtml(title, pillText, pillClass, rows, lat, lng) {
    return `
      <div class="emora-gm-popup">
        <div style="margin-bottom:5px;"><span class="apc-pill ${pillClass}" style="font-size:10px;padding:2px 8px;">${esc(pillText)}</span></div>
        <div style="font-weight:800;font-size:13.5px;color:#111827;margin-bottom:5px;">${esc(title)}</div>
        ${rows.map(([k, v]) => `<div><strong>${esc(k)}:</strong> ${esc(v)}</div>`).join('')}
        ${lat != null && lng != null ? directionsBtnHtml(lat, lng) : ''}
      </div>
    `;
  }

  function buildHoverTooltipHtml(badgeText, badgeColor, title, desc) {
    return `
      <div>
        <div class="emora-dot-tt-badge">
          <span class="emora-dot-tt-dot" style="background:${badgeColor};"></span>
          <span>${esc(badgeText)}</span>
        </div>
        <div class="emora-dot-tt-title">${esc(title)}</div>
        <div class="emora-dot-tt-desc">${esc(desc)}</div>
      </div>
    `;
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

  function updateCoordsReadout(lat, lng) {
    const el = document.getElementById('gm-coords-readout');
    if (el && Number.isFinite(lat) && Number.isFinite(lng)) {
      el.textContent = `${lat.toFixed(4)}° N, ${lng.toFixed(4)}° E • Jigawa State`;
    }
  }

  function syncChipUiFromCheckboxes() {
    const mapIds = {
      pus: 'toggle-pus',
      wards: 'toggle-wards',
      lgas: 'toggle-lgas',
      incidents: 'toggle-incidents',
      blink: 'toggle-blink',
    };
    document.querySelectorAll('[data-chip]').forEach((btn) => {
      const key = btn.getAttribute('data-chip');
      const cb = document.getElementById(mapIds[key]);
      const checked = Boolean(cb?.checked);
      if (key === 'incidents') {
        btn.classList.toggle('active-sos', checked);
        btn.classList.remove('active');
      } else {
        btn.classList.toggle('active', checked);
      }
    });
  }

  function setMapType(type) {
    if (!['roadmap', 'satellite', 'hybrid', 'terrain'].includes(type)) return;
    currentMapType = type;

    // Update thumbnail menu & bottom-left button
    const preview = document.getElementById('gm-layers-preview');
    const label = document.getElementById('gm-layers-label');
    if (preview) {
      preview.className = `emora-gm-layers-preview mode-${type}`;
    }
    if (label) {
      label.textContent = type === 'roadmap' ? 'Layers' : type.charAt(0).toUpperCase() + type.slice(1);
    }
    document.querySelectorAll('[data-map-type]').forEach((card) => {
      card.classList.toggle('active', card.getAttribute('data-map-type') === type);
    });

    const isDarkBackdrop = type === 'satellite' || type === 'hybrid';
    const maskFill = isDarkBackdrop ? '#0F172A' : '#EDF2F7';

    if (engine === 'google' && gMap) {
      gMap.setMapTypeId(type);
      if (gWorldMask) {
        gWorldMask.setOptions({ fillColor: maskFill });
      }
      return;
    }

    if (map) {
      const toggleRoads = document.getElementById('toggle-roads');
      const showBase = toggleRoads ? toggleRoads.checked : true;
      ['roadmap', 'satellite', 'terrain', 'hybridLabels'].forEach((k) => {
        if (baseLayers[k] && map.hasLayer(baseLayers[k])) {
          map.removeLayer(baseLayers[k]);
        }
      });
      if (showBase) {
        if (type === 'hybrid') {
          baseLayers.satellite?.addTo(map);
          baseLayers.hybridLabels?.addTo(map);
        } else {
          baseLayers[type]?.addTo(map);
        }
      }
      if (jigawaMaskLayer) {
        jigawaMaskLayer.setStyle({ fillColor: maskFill });
      }
    }
  }

  function syncVisibility() {
    syncChipUiFromCheckboxes();
    const toggleBlink = document.getElementById('toggle-blink');
    const toggleRoads = document.getElementById('toggle-roads');
    const toggleLgas = document.getElementById('toggle-lgas');
    const togglePus = document.getElementById('toggle-pus');
    const toggleWards = document.getElementById('toggle-wards');
    const toggleIncidents = document.getElementById('toggle-incidents');

    if (stageEl) {
      stageEl.classList.toggle('emora-blink-paused', !toggleBlink?.checked);
    }

    if (engine === 'google' && gMap) {
      if (toggleLgas) {
        gMap.data.setStyle({
          visible: toggleLgas.checked,
          strokeColor: '#1E9FD0',
          strokeWeight: 1.5,
          fillColor: '#3BA656',
          fillOpacity: 0.08,
        });
      }
      const visMap = {
        pu: Boolean(togglePus?.checked),
        ward: Boolean(toggleWards?.checked),
        incident: Boolean(toggleIncidents?.checked),
      };
      gMarkers.forEach((m) => m.setVisible(visMap[m.__kind] !== false));
      return;
    }

    if (!map) return;
    if (toggleRoads) setMapType(currentMapType);
    if (lgaPolygonLayer && toggleLgas) {
      toggleLgas.checked ? map.addLayer(lgaPolygonLayer) : map.removeLayer(lgaPolygonLayer);
    }
    if (puCluster) togglePus?.checked ? map.addLayer(puCluster) : map.removeLayer(puCluster);
    if (wardCluster) toggleWards?.checked ? map.addLayer(wardCluster) : map.removeLayer(wardCluster);
    if (incidentCluster) toggleIncidents?.checked ? map.addLayer(incidentCluster) : map.removeLayer(incidentCluster);
  }

  function flyToEntry(item) {
    if (!item || item.lat == null || item.lng == null) return;
    const zoom = item.zoom || (item.kind === 'LGA' ? 11 : item.kind === 'Ward' ? 13 : 15);
    updateCoordsReadout(item.lat, item.lng);

    if (engine === 'google' && gMap) {
      gMap.panTo({ lat: item.lat, lng: item.lng });
      gMap.setZoom(zoom);
      if (item.popupHtml && gInfoWindow) {
        gInfoWindow.setPosition({ lat: item.lat, lng: item.lng });
        gInfoWindow.setContent(item.popupHtml);
        gInfoWindow.open(gMap);
      }
      return;
    }

    if (map) {
      map.flyTo([item.lat, item.lng], zoom, { duration: 0.65 });
      if (item.marker && item.cluster?.zoomToShowLayer) {
        item.cluster.zoomToShowLayer(item.marker, () => item.marker.openPopup());
      } else if (item.popupHtml) {
        L.popup().setLatLng([item.lat, item.lng]).setContent(item.popupHtml).openOn(map);
      }
    }
  }

  function renderSearchResults(q) {
    const dropdown = document.getElementById('gm-search-results');
    const clearBtn = document.getElementById('gm-search-clear');
    if (!dropdown) return;
    const term = String(q || '').trim().toLowerCase();
    if (clearBtn) clearBtn.classList.toggle('visible', term.length > 0);
    if (!term) {
      dropdown.classList.remove('open');
      dropdown.innerHTML = '';
      return;
    }

    const hits = searchIndex
      .filter((it) => it.searchText.includes(term))
      .slice(0, 12);

    if (!hits.length) {
      dropdown.innerHTML = '<div style="padding:10px 14px;font-size:12.5px;color:#526071;">No matching Jigawa LGA, Ward, or Polling Unit found.</div>';
      dropdown.classList.add('open');
      return;
    }

    dropdown.innerHTML = hits.map((it, i) => `
      <button type="button" class="emora-gm-search-item" data-hit-idx="${i}">
        <span style="min-width:0;">
          <div style="font-size:13px;font-weight:700;color:#111827;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${esc(it.title)}</div>
          <div style="font-size:11px;color:#526071;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${esc(it.subtitle)}</div>
        </span>
        <span class="apc-pill ${it.badgeClass}" style="font-size:10px;padding:2px 7px;flex-shrink:0;">${esc(it.kind)}</span>
      </button>
    `).join('');
    dropdown.classList.add('open');

    dropdown.querySelectorAll('[data-hit-idx]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const idx = Number(btn.getAttribute('data-hit-idx'));
        dropdown.classList.remove('open');
        flyToEntry(hits[idx]);
      });
    });
  }

  function recenterJigawa() {
    if (engine === 'google' && gMap && jigawaBounds) {
      gMap.fitBounds(jigawaBounds);
      return;
    }
    if (map && jigawaBounds) {
      map.fitBounds(jigawaBounds, { padding: [16, 16] });
    }
  }

  function wireUiOnce() {
    if (uiWired) return;
    uiWired = true;
    stageEl = document.getElementById('emora-gm-stage');

    const lgaSelect = document.getElementById('gis-lga-filter');
    const wardSelect = document.getElementById('gis-ward-filter');
    const searchInput = document.getElementById('gm-search-input');
    const clearBtn = document.getElementById('gm-search-clear');
    const layersToggle = document.getElementById('gm-layers-toggle');
    const layersMenu = document.getElementById('gm-layers-menu');

    lgaSelect?.addEventListener('change', () => populateWardOptions(allWardsCatalog, lgaSelect, wardSelect));
    ['toggle-blink', 'toggle-roads', 'toggle-lgas', 'toggle-pus', 'toggle-wards', 'toggle-incidents'].forEach((id) => {
      document.getElementById(id)?.addEventListener('change', syncVisibility);
    });
    document.getElementById('gis-refresh-btn')?.addEventListener('click', () => loadData());

    document.querySelectorAll('[data-chip]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const key = btn.getAttribute('data-chip');
        const mapIds = { pus: 'toggle-pus', wards: 'toggle-wards', lgas: 'toggle-lgas', incidents: 'toggle-incidents', blink: 'toggle-blink' };
        const cb = document.getElementById(mapIds[key]);
        if (cb) {
          cb.checked = !cb.checked;
          syncVisibility();
        }
      });
    });

    layersToggle?.addEventListener('click', (e) => {
      e.stopPropagation();
      layersMenu?.classList.toggle('open');
    });

    document.querySelectorAll('[data-map-type]').forEach((card) => {
      card.addEventListener('click', () => {
        setMapType(card.getAttribute('data-map-type'));
        layersMenu?.classList.remove('open');
      });
    });

    document.addEventListener('click', (e) => {
      if (layersMenu?.classList.contains('open') && !e.target.closest('.emora-gm-layers-wrap')) {
        layersMenu.classList.remove('open');
      }
      const dropdown = document.getElementById('gm-search-results');
      if (dropdown?.classList.contains('open') && !e.target.closest('.emora-gm-search-wrap')) {
        dropdown.classList.remove('open');
      }
    });

    searchInput?.addEventListener('input', (e) => renderSearchResults(e.target.value));
    searchInput?.addEventListener('focus', (e) => {
      if (e.target.value.trim()) renderSearchResults(e.target.value);
    });
    clearBtn?.addEventListener('click', () => {
      if (searchInput) searchInput.value = '';
      renderSearchResults('');
    });

    document.getElementById('gm-zoom-in')?.addEventListener('click', () => {
      if (engine === 'google' && gMap) gMap.setZoom((gMap.getZoom() || 8) + 1);
      else if (map) map.zoomIn();
    });
    document.getElementById('gm-zoom-out')?.addEventListener('click', () => {
      if (engine === 'google' && gMap) gMap.setZoom((gMap.getZoom() || 8) - 1);
      else if (map) map.zoomOut();
    });
    document.getElementById('gm-recenter')?.addEventListener('click', recenterJigawa);
    document.getElementById('gm-fullscreen')?.addEventListener('click', async () => {
      if (!stageEl) return;
      try {
        if (!document.fullscreenElement) await stageEl.requestFullscreen();
        else await document.exitFullscreen();
        window.setTimeout(() => map?.invalidateSize(), 150);
      } catch (_) {}
    });
  }

  function loadGoogleMapsSdk(apiKey) {
    return new Promise((resolve, reject) => {
      if (window.google?.maps?.Map) return resolve(window.google.maps);
      const script = document.createElement('script');
      script.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(apiKey)}&v=weekly`;
      script.async = true;
      script.defer = true;
      script.onload = () => (window.google?.maps?.Map ? resolve(window.google.maps) : reject(new Error('Google Maps unavailable')));
      script.onerror = () => reject(new Error('Google Maps script failed to load'));
      document.head.appendChild(script);
    });
  }

  async function initGoogleEngine(containerId, bundle, apiKey) {
    const gmaps = await loadGoogleMapsSdk(apiKey);
    engine = 'google';
    const container = document.getElementById(containerId);
    gMap = new gmaps.Map(container, {
      center: JIGAWA_CENTER,
      zoom: 9,
      minZoom: 8,
      maxZoom: 19,
      mapTypeId: currentMapType,
      disableDefaultUI: true,
      streetViewControl: true,
      gestureHandling: 'greedy',
    });
    gInfoWindow = new gmaps.InfoWindow();

    gMap.addListener('mousemove', (e) => {
      if (e.latLng) updateCoordsReadout(e.latLng.lat(), e.latLng.lng());
    });

    if (bundle?.state) {
      const worldMask = buildWorldMaskGeoJson(bundle.state);
      const maskPaths = worldMask.geometry.coordinates.map((ring) =>
        ring.map(([lng, lat]) => ({ lat, lng }))
      );
      gWorldMask = new gmaps.Polygon({
        paths: maskPaths,
        strokeWeight: 0,
        fillColor: '#EDF2F7',
        fillOpacity: 1.0,
        clickable: false,
        zIndex: 10,
        map: gMap,
      });

      const statePolys = [];
      const sGeom = bundle.state.geometry;
      const rings = sGeom?.type === 'Polygon' ? [sGeom.coordinates[0]] : (sGeom?.coordinates || []).map((p) => p[0]);
      rings.forEach((ring) => statePolys.push(ring.map(([lng, lat]) => ({ lat, lng }))));

      gStateBorder = new gmaps.Polygon({
        paths: statePolys,
        strokeColor: '#3BA656',
        strokeWeight: 3,
        fillOpacity: 0,
        clickable: false,
        zIndex: 20,
        map: gMap,
      });

      const bounds = new gmaps.LatLngBounds();
      statePolys.forEach((r) => r.forEach((pt) => bounds.extend(pt)));
      jigawaBounds = bounds;
      gMap.fitBounds(bounds);
    }

    if (bundle?.lgas) {
      gMap.data.addGeoJson(bundle.lgas);
      gMap.data.setStyle({
        strokeColor: '#1E9FD0',
        strokeWeight: 1.5,
        fillColor: '#3BA656',
        fillOpacity: 0.08,
      });
      gMap.data.addListener('click', (ev) => {
        const name = ev.feature.getProperty('shapeName') || '';
        const lgaSelect = document.getElementById('gis-lga-filter');
        const target = Array.from(lgaSelect?.options || []).find(
          (o) => o.textContent.trim().toLowerCase() === name.trim().toLowerCase()
        );
        if (target && lgaSelect) {
          lgaSelect.value = target.value;
          lgaSelect.dispatchEvent(new Event('change'));
          loadData();
        }
      });
    }

    gBlinkOverlayClass = class extends gmaps.OverlayView {
      constructor(pos, html, onClick, tooltipHtml) {
        super();
        this.pos = pos;
        this.html = html;
        this.onClick = onClick;
        this.tooltipHtml = tooltipHtml || '';
        this.div = null;
      }
      onAdd() {
        this.div = document.createElement('div');
        this.div.style.position = 'absolute';
        this.div.style.transform = 'translate(-50%, -50%)';
        this.div.style.cursor = 'pointer';
        this.div.innerHTML = this.html + (this.tooltipHtml ? `<div class="emora-g-hover-tip">${this.tooltipHtml}</div>` : '');
        const tip = this.div.querySelector('.emora-g-hover-tip');
        if (tip) {
          this.div.addEventListener('mouseenter', () => { tip.style.display = 'block'; });
          this.div.addEventListener('mouseleave', () => { tip.style.display = 'none'; });
        }
        this.div.addEventListener('click', () => this.onClick?.());
        this.getPanes()?.overlayMouseTarget.appendChild(this.div);
      }
      draw() {
        const pt = this.getProjection()?.fromLatLngToDivPixel(this.pos);
        if (pt && this.div) {
          this.div.style.left = `${pt.x}px`;
          this.div.style.top = `${pt.y}px`;
        }
      }
      onRemove() {
        this.div?.remove();
        this.div = null;
      }
    };
  }

  function initLeafletEngine(containerId, bundle) {
    if (typeof L === 'undefined') return;
    engine = 'leaflet';

    map = L.map(containerId, {
      zoomControl: false,
      minZoom: 8,
      maxZoom: 18,
      maxBoundsViscosity: 1.0,
    }).setView([JIGAWA_CENTER.lat, JIGAWA_CENTER.lng], 8);

    map.on('mousemove', (e) => updateCoordsReadout(e.latlng.lat, e.latlng.lng));

    map.createPane('hybridLabelsPane');
    map.getPane('hybridLabelsPane').style.zIndex = '340';
    map.getPane('hybridLabelsPane').style.pointerEvents = 'none';

    map.createPane('jigawaMaskPane');
    map.getPane('jigawaMaskPane').style.zIndex = '350';
    map.getPane('jigawaMaskPane').style.pointerEvents = 'none';

    map.createPane('jigawaLgaPane');
    map.getPane('jigawaLgaPane').style.zIndex = '360';

    map.createPane('jigawaBorderPane');
    map.getPane('jigawaBorderPane').style.zIndex = '365';
    map.getPane('jigawaBorderPane').style.pointerEvents = 'none';

    baseLayers = {
      roadmap: L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}', {
        maxZoom: 18,
        attribution: '&copy; Esri Street Map | Jigawa State Only (E-Mora)',
      }),
      satellite: L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
        maxZoom: 18,
        attribution: '&copy; Esri World Imagery | Jigawa State Only (E-Mora)',
      }),
      hybridLabels: L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}', {
        maxZoom: 18,
        pane: 'hybridLabelsPane',
      }),
      terrain: L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Topo_Map/MapServer/tile/{z}/{y}/{x}', {
        maxZoom: 18,
        attribution: '&copy; Esri World Topo | Jigawa State Only (E-Mora)',
      }),
    };

    baseLayers.roadmap.addTo(map);

    if (bundle?.state) {
      const stateLayer = L.geoJSON(bundle.state, {
        pane: 'jigawaBorderPane',
        style: { color: '#3BA656', weight: 3.2, fill: false, opacity: 1 },
      }).addTo(map);

      jigawaBounds = stateLayer.getBounds();
      map.fitBounds(jigawaBounds, { padding: [16, 16] });
      map.setMaxBounds(jigawaBounds.pad(0.08));

      jigawaMaskLayer = L.geoJSON(buildWorldMaskGeoJson(bundle.state), {
        pane: 'jigawaMaskPane',
        interactive: false,
        style: {
          stroke: false,
          fillColor: '#EDF2F7',
          fillOpacity: 1.0,
        },
      }).addTo(map);
    }

    if (bundle?.lgas) {
      lgaPolygonLayer = L.geoJSON(bundle.lgas, {
        pane: 'jigawaLgaPane',
        style: {
          color: '#1E9FD0',
          weight: 1.4,
          fillColor: '#3BA656',
          fillOpacity: 0.08,
        },
        onEachFeature(feature, layer) {
          const name = feature?.properties?.shapeName || 'LGA';
          layer.bindTooltip(`LGA: ${name}`, { sticky: true });
          layer.on('mouseover', () => {
            layer.setStyle({ fillColor: '#5DC4E7', fillOpacity: 0.24, weight: 2.3 });
          });
          layer.on('mouseout', () => {
            lgaPolygonLayer.resetStyle(layer);
          });
          layer.on('click', () => {
            const lgaSelect = document.getElementById('gis-lga-filter');
            if (!lgaSelect) return;
            const target = Array.from(lgaSelect.options).find(
              (o) => o.textContent.trim().toLowerCase() === name.trim().toLowerCase()
            );
            if (target) {
              lgaSelect.value = target.value;
              lgaSelect.dispatchEvent(new Event('change'));
              loadData();
            }
          });
        },
      }).addTo(map);
    }

    puCluster = L.markerClusterGroup({ chunkedLoading: true, chunkInterval: 100, chunkDelay: 25, maxClusterRadius: 46, showCoverageOnHover: false });
    wardCluster = L.markerClusterGroup({ chunkedLoading: true, maxClusterRadius: 40, showCoverageOnHover: false });
    incidentCluster = L.markerClusterGroup({ maxClusterRadius: 34, showCoverageOnHover: false });

    const clusterTip = L.tooltip({ direction: 'top', offset: [0, -14], opacity: 0.98, className: 'emora-dot-tooltip' });
    const attachClusterHover = (clusterGroup, badgeText, badgeColor, pluralLabel) => {
      clusterGroup.on('clustermouseover', (a) => {
        const count = a.layer.getChildCount();
        clusterTip
          .setLatLng(a.layer.getLatLng())
          .setContent(buildHoverTooltipHtml(
            badgeText,
            badgeColor,
            `${count.toLocaleString()} ${pluralLabel} in this group`,
            'Click cluster bubble to zoom in and see individual blinking dots.',
          ));
        map.openTooltip(clusterTip);
      });
      clusterGroup.on('clustermouseout', () => {
        map.closeTooltip(clusterTip);
      });
    };
    attachClusterHover(puCluster, 'Polling Units Cluster', '#3BA656', 'Polling Units');
    attachClusterHover(wardCluster, 'Electoral Wards Cluster', '#267D3E', 'Wards');
    attachClusterHover(incidentCluster, 'Alerts & Incidents Cluster', '#E62B34', 'Alerts / Incidents');

    map.on('tooltipopen', (e) => {
      const tip = e.tooltip;
      if (!tip?.options?.className?.includes('emora-dot-tooltip')) return;
      const ll = tip.getLatLng();
      if (!ll) return;
      const pt = map.latLngToContainerPoint(ll);
      const wantDir = pt.y < 155 ? 'bottom' : 'top';
      const wantOffset = L.point(0, wantDir === 'bottom' ? 12 : -10);
      if (tip.options.direction !== wantDir) {
        tip.options.direction = wantDir;
        tip.options.offset = wantOffset;
        tip.update();
      }
    });

    map.addLayer(puCluster);
    map.addLayer(wardCluster);
    map.addLayer(incidentCluster);
  }

  async function init(containerId) {
    const container = document.getElementById(containerId);
    if (!container) return;

    wireUiOnce();

    if (map || gMap) {
      if (map) {
        map.invalidateSize();
        recenterJigawa();
      }
      await loadData();
      return;
    }

    let gisCfg = { provider: 'google_style_leaflet', google_maps_api_key: null };
    let geoBundle = null;
    try {
      const [cfgRes, geoRes] = await Promise.all([
        fetch('/api/v1/gis/config', { headers: { Accept: 'application/json' } }),
        fetch('/assets/jigawa-map.geojson', { headers: { Accept: 'application/json' } }),
      ]);
      if (cfgRes.ok) gisCfg = (await cfgRes.json()).data || gisCfg;
      if (geoRes.ok) geoBundle = await geoRes.json();
    } catch (_) {}

    const badge = document.getElementById('gis-engine-badge');
    if (gisCfg.provider === 'google_maps' && gisCfg.google_maps_api_key) {
      try {
        await initGoogleEngine(containerId, geoBundle, gisCfg.google_maps_api_key);
        if (badge) badge.textContent = 'Google Maps API Active • Street View Ready';
      } catch (_) {
        initLeafletEngine(containerId, geoBundle);
        if (badge) badge.textContent = 'Google-Style Map • Roadmap / Satellite / Hybrid / Terrain';
      }
    } else {
      initLeafletEngine(containerId, geoBundle);
      if (badge) badge.textContent = 'Google-Style Map • Roadmap / Satellite / Hybrid / Terrain';
    }

    setMapType(currentMapType);
    syncVisibility();
    await loadData(true);
  }

  function clearGoogleMarkers() {
    gMarkers.forEach((m) => m.setMap?.(null));
    gMarkers = [];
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

    const nextIndex = [];

    if (lgaPolygonLayer) {
      lgaPolygonLayer.eachLayer((layer) => {
        const name = layer.feature?.properties?.shapeName;
        if (!name || !layer.getBounds) return;
        const center = layer.getBounds().getCenter();
        nextIndex.push({
          kind: 'LGA',
          badgeClass: 'apc-pill-green',
          title: `${name} LGA`,
          subtitle: 'Jigawa State Local Government Area',
          searchText: `${name} lga jigawa`.toLowerCase(),
          lat: center.lat,
          lng: center.lng,
          zoom: 11,
          popupHtml: buildPopupHtml(`${name} LGA`, 'Jigawa LGA Boundary', 'apc-pill-green', [
            ['State', 'Jigawa State'],
            ['Center', `${center.lat.toFixed(4)}, ${center.lng.toFixed(4)}`],
          ], center.lat, center.lng),
        });
      });
    }

    if (geoRes.ok) {
      const gData = (await geoRes.json()).data || {};
      const summary = gData.summary || { lgas: 0, wards: 0, polling_units: 0 };
      if (tierEl) tierEl.textContent = `Coordinate Tier: ${String(gData.precision_tier || 'none').toUpperCase().replace(/_/g, ' ')}`;
      if (pillEl) pillEl.textContent = `${summary.lgas.toLocaleString()} LGAs • ${summary.wards.toLocaleString()} Wards • ${summary.polling_units.toLocaleString()} Polling Units`;

      if (initialLoad && lgaSelect && Array.isArray(gData.lgas)) {
        lgaSelect.innerHTML = `<option value="">All Jigawa LGAs (${gData.lgas.length})</option>` +
          gData.lgas.map((l) => `<option value="${l.id}">${esc(l.name)}</option>`).join('');
      }
      if (!lga && !ward && Array.isArray(gData.wards) && gData.wards.length > 0) {
        allWardsCatalog = gData.wards;
        if (wardSelect) populateWardOptions(allWardsCatalog, lgaSelect, wardSelect);
      }

      if (engine === 'google' && gMap && gBlinkOverlayClass) {
        clearGoogleMarkers();
        const gmaps = window.google.maps;

        (gData.wards || []).forEach((w) => {
          if (w.lat == null || w.lng == null) return;
          const popupHtml = buildPopupHtml(`Ward: ${w.name}`, 'Jigawa Ward', 'apc-pill-green', [
            ['Code', w.code],
            ['LGA', w.lga_name],
            ['Status', w.status],
          ], w.lat, w.lng);
          const hoverHtml = buildHoverTooltipHtml(
            'Jigawa Electoral Ward',
            '#267D3E',
            w.name,
            `Code ${w.code} • ${w.lga_name} LGA (Click for details)`,
          );
          const ov = new gBlinkOverlayClass(
            new gmaps.LatLng(w.lat, w.lng),
            '<span class="emora-blink-dot emora-dot-ward" style="width:12px;height:12px;"></span>',
            () => { gInfoWindow.setPosition({ lat: w.lat, lng: w.lng }); gInfoWindow.setContent(popupHtml); gInfoWindow.open(gMap); },
            hoverHtml,
          );
          ov.__kind = 'ward';
          ov.setVisible = (v) => { if (ov.div) ov.div.style.display = v ? 'block' : 'none'; };
          ov.setMap(gMap);
          gMarkers.push(ov);
          nextIndex.push({
            kind: 'Ward',
            badgeClass: 'apc-pill-green',
            title: w.name,
            subtitle: `${w.lga_name} • ${w.code}`,
            searchText: `${w.name} ${w.lga_name} ${w.code}`.toLowerCase(),
            lat: w.lat,
            lng: w.lng,
            popupHtml,
          });
        });

        (gData.polling_units || []).slice(0, 650).forEach((pu) => {
          if (pu.lat == null || pu.lng == null) return;
          const cls = pu.status === 'source_verified' ? 'emora-dot-pu' : 'emora-dot-pu-unverified';
          const popupHtml = buildPopupHtml(pu.name, 'Polling Unit', 'apc-pill-blue', [
            ['PU Code', pu.code],
            ['Ward', pu.ward_name],
            ['LGA', pu.lga_name],
            ['Status', pu.status],
          ], pu.lat, pu.lng);
          const hoverHtml = buildHoverTooltipHtml(
            'Polling Unit',
            pu.status === 'source_verified' ? '#3BA656' : '#5DC4E7',
            pu.name,
            `PU ${pu.code} • ${pu.ward_name}, ${pu.lga_name} LGA`,
          );
          const ov = new gBlinkOverlayClass(
            new gmaps.LatLng(pu.lat, pu.lng),
            `<span class="emora-blink-dot ${cls}" style="width:10px;height:10px;"></span>`,
            () => { gInfoWindow.setPosition({ lat: pu.lat, lng: pu.lng }); gInfoWindow.setContent(popupHtml); gInfoWindow.open(gMap); },
            hoverHtml,
          );
          ov.__kind = 'pu';
          ov.setVisible = (v) => { if (ov.div) ov.div.style.display = v ? 'block' : 'none'; };
          ov.setMap(gMap);
          gMarkers.push(ov);
          nextIndex.push({
            kind: 'PU',
            badgeClass: 'apc-pill-blue',
            title: pu.name,
            subtitle: `${pu.lga_name} • ${pu.ward_name} (${pu.code})`,
            searchText: `${pu.name} ${pu.code} ${pu.ward_name} ${pu.lga_name}`.toLowerCase(),
            lat: pu.lat,
            lng: pu.lng,
            popupHtml,
          });
        });
      } else if (map) {
        wardCluster.clearLayers();
        const wardMarkers = [];
        (gData.wards || []).forEach((w) => {
          if (w.lat == null || w.lng == null) return;
          const popupHtml = buildPopupHtml(`Ward: ${w.name}`, 'Jigawa Ward', 'apc-pill-green', [
            ['Code', w.code],
            ['LGA', w.lga_name],
            ['Status', w.status],
          ], w.lat, w.lng);
          const hoverHtml = buildHoverTooltipHtml(
            'Jigawa Electoral Ward',
            '#267D3E',
            w.name,
            `Code ${w.code} • ${w.lga_name} LGA (Click for details)`,
          );
          const m = L.marker([w.lat, w.lng], { icon: makeBlinkIcon('emora-dot-ward', 12) });
          m.bindTooltip(hoverHtml, { direction: 'top', offset: [0, -8], opacity: 0.98, className: 'emora-dot-tooltip' });
          m.bindPopup(popupHtml);
          wardMarkers.push(m);
          nextIndex.push({
            kind: 'Ward',
            badgeClass: 'apc-pill-green',
            title: w.name,
            subtitle: `${w.lga_name} • ${w.code}`,
            searchText: `${w.name} ${w.lga_name} ${w.code}`.toLowerCase(),
            lat: w.lat,
            lng: w.lng,
            marker: m,
            cluster: wardCluster,
            popupHtml,
          });
        });
        if (wardMarkers.length) wardCluster.addLayers(wardMarkers);

        puCluster.clearLayers();
        const puMarkers = [];
        (gData.polling_units || []).forEach((pu) => {
          if (pu.lat == null || pu.lng == null) return;
          const cls = pu.status === 'source_verified' ? 'emora-dot-pu' : 'emora-dot-pu-unverified';
          const popupHtml = buildPopupHtml(pu.name, 'Polling Unit', 'apc-pill-blue', [
            ['PU Code', pu.code],
            ['Ward', pu.ward_name],
            ['LGA', pu.lga_name],
            ['Status', pu.status],
          ], pu.lat, pu.lng);
          const hoverHtml = buildHoverTooltipHtml(
            'Polling Unit',
            pu.status === 'source_verified' ? '#3BA656' : '#5DC4E7',
            pu.name,
            `PU ${pu.code} • ${pu.ward_name}, ${pu.lga_name} LGA`,
          );
          const m = L.marker([pu.lat, pu.lng], { icon: makeBlinkIcon(cls, 10) });
          m.bindTooltip(hoverHtml, { direction: 'top', offset: [0, -7], opacity: 0.98, className: 'emora-dot-tooltip' });
          m.bindPopup(popupHtml);
          puMarkers.push(m);
          nextIndex.push({
            kind: 'PU',
            badgeClass: 'apc-pill-blue',
            title: pu.name,
            subtitle: `${pu.lga_name} • ${pu.ward_name} (${pu.code})`,
            searchText: `${pu.name} ${pu.code} ${pu.ward_name} ${pu.lga_name}`.toLowerCase(),
            lat: pu.lat,
            lng: pu.lng,
            marker: m,
            cluster: puCluster,
            popupHtml,
          });
        });
        if (puMarkers.length) puCluster.addLayers(puMarkers);

        if ((lga || ward) && (puMarkers.length || wardMarkers.length)) {
          const bounds = L.latLngBounds([]);
          puMarkers.forEach((m) => bounds.extend(m.getLatLng()));
          wardMarkers.forEach((m) => bounds.extend(m.getLatLng()));
          if (bounds.isValid()) map.fitBounds(bounds, { padding: [30, 30], maxZoom: 14 });
        } else if (jigawaBounds && !lga && !ward) {
          recenterJigawa();
        }
      }
    }

    if (incRes.ok) {
      const incData = (await incRes.json()).data || {};
      const sevColors = { critical: '#E62B34', high: '#885623', medium: '#5DC4E7', low: '#3BA656' };

      if (engine === 'google' && gMap && gBlinkOverlayClass) {
        const gmaps = window.google.maps;
        (incData.features || []).forEach((f) => {
          const [lng, lat] = f.geometry.coordinates;
          const p = f.properties || {};
          const isSos = Boolean(p.is_emergency_sos);
          const color = isSos ? '#E62B34' : (sevColors[p.severity] || '#E62B34');
          const popupHtml = p.reference_code
            ? buildPopupHtml(p.reference_code, isSos ? `EMERGENCY SOS (${String(p.emergency_status || 'active').toUpperCase()})` : 'Incident Report', 'apc-pill-red', [
                ['Category', p.category],
                ['Severity', p.severity],
                ['LGA', p.lga_name],
                ...(p.polling_unit_name ? [['Polling Unit', p.polling_unit_name]] : []),
              ], lat, lng)
            : buildPopupHtml(p.lga_name || 'LGA Activity', 'Aggregate', 'apc-pill-red', [['Incidents', p.incident_count]], lat, lng);
          const hoverHtml = p.reference_code
            ? buildHoverTooltipHtml(
                isSos ? `Emergency SOS (${String(p.emergency_status || 'active').toUpperCase()})` : `Incident • ${String(p.severity || 'alert').toUpperCase()}`,
                color,
                `${p.reference_code} • ${p.category}`,
                `${p.lga_name} LGA${p.polling_unit_name ? ` • ${p.polling_unit_name}` : ''} (Click for details)`,
              )
            : buildHoverTooltipHtml(
                'LGA Incident Summary',
                '#E62B34',
                p.lga_name || 'LGA Activity',
                `${p.incident_count} reported incident(s) in this LGA`,
              );
          const ov = new gBlinkOverlayClass(
            new gmaps.LatLng(lat, lng),
            `<span class="emora-blink-dot ${isSos ? 'emora-dot-sos' : 'emora-dot-incident'}" style="width:${isSos ? 18 : 14}px;height:${isSos ? 18 : 14}px;background-color:${color};"></span>`,
            () => { gInfoWindow.setPosition({ lat, lng }); gInfoWindow.setContent(popupHtml); gInfoWindow.open(gMap); },
            hoverHtml,
          );
          ov.__kind = 'incident';
          ov.setVisible = (v) => { if (ov.div) ov.div.style.display = v ? 'block' : 'none'; };
          ov.setMap(gMap);
          gMarkers.push(ov);
        });
      } else if (map) {
        incidentCluster.clearLayers();
        (incData.features || []).forEach((f) => {
          const [lng, lat] = f.geometry.coordinates;
          const p = f.properties || {};
          const isSos = Boolean(p.is_emergency_sos);
          const color = isSos ? '#E62B34' : (sevColors[p.severity] || '#E62B34');
          const popupHtml = p.reference_code
            ? buildPopupHtml(p.reference_code, isSos ? `EMERGENCY SOS (${String(p.emergency_status || 'active').toUpperCase()})` : 'Incident Report', 'apc-pill-red', [
                ['Category', p.category],
                ['Severity', p.severity],
                ['LGA', p.lga_name],
                ...(p.polling_unit_name ? [['Polling Unit', p.polling_unit_name]] : []),
              ], lat, lng)
            : buildPopupHtml(p.lga_name || 'LGA Activity', 'Aggregate', 'apc-pill-red', [['Incidents', p.incident_count]], lat, lng);
          const hoverHtml = p.reference_code
            ? buildHoverTooltipHtml(
                isSos ? `Emergency SOS (${String(p.emergency_status || 'active').toUpperCase()})` : `Incident • ${String(p.severity || 'alert').toUpperCase()}`,
                color,
                `${p.reference_code} • ${p.category}`,
                `${p.lga_name} LGA${p.polling_unit_name ? ` • ${p.polling_unit_name}` : ''} (Click for details)`,
              )
            : buildHoverTooltipHtml(
                'LGA Incident Summary',
                '#E62B34',
                p.lga_name || 'LGA Activity',
                `${p.incident_count} reported incident(s) in this LGA`,
              );
          const m = L.marker([lat, lng], {
            icon: makeBlinkIcon(isSos ? 'emora-dot-sos' : 'emora-dot-incident', isSos ? 18 : 14, color),
          });
          m.bindTooltip(hoverHtml, { direction: 'top', offset: [0, -10], opacity: 0.98, className: 'emora-dot-tooltip' });
          m.bindPopup(popupHtml);
          incidentCluster.addLayer(m);
          if (p.reference_code) {
            nextIndex.unshift({
              kind: isSos ? 'SOS' : 'Incident',
              badgeClass: 'apc-pill-red',
              title: p.reference_code,
              subtitle: `${p.category} • ${p.lga_name}`,
              searchText: `${p.reference_code} ${p.category} ${p.lga_name} ${p.polling_unit_name || ''}`.toLowerCase(),
              lat,
              lng,
              marker: m,
              cluster: incidentCluster,
              popupHtml,
            });
          }
        });
      }
    }

    searchIndex = nextIndex;
    syncVisibility();
  }

  return { init, loadData, setMapType };
})();
