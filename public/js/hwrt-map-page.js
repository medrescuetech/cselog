/* /map page: open-entry pins, popups, POI quick-add, view controls. Needs hwrt-geo, hwrt-map, hwrt-draw.
 * Server values come from data-* attributes on #map. */
(async () => {
  const mapEl = document.getElementById('map');
  const statusEl = document.getElementById('map-status');
  const statusText = document.getElementById('map-status-text');
  const retry = document.getElementById('map-retry');
  let warningTimer = null;

  function showNotice(message, fatal = false) {
    clearTimeout(warningTimer);
    statusText.textContent = message;
    statusEl.className = 'absolute top-3 left-1/2 -translate-x-1/2 z-[1100] max-w-xl rounded-lg border px-4 py-3 text-sm shadow-xl '
      + (fatal ? 'bg-red-950/95 border-red-700 text-red-100' : 'bg-amber-950/95 border-amber-700 text-amber-100');
    retry.classList.toggle('hidden', !fatal);
    if (!fatal) warningTimer = setTimeout(() => statusEl.classList.add('hidden'), 8000);
  }

  mapEl.addEventListener('hwrt:warning', e => showNotice(e.detail.message, false));
  mapEl.addEventListener('hwrt:error', e => showNotice(e.detail.message, true));

  try {
    if (!window.L) throw new Error('Leaflet did not load. Check network/CDN access.');

    const cm = await HwrtMap.create('map', { collapsed: false, viewKey: 'main', poiDelete: true });
    const { map, pins, toLL, fromLL } = cm;

    const drawCtl = window.HwrtDraw ? HwrtDraw.attach(cm) : null;

    // --- POI quick-add ---
    const addBtn = document.getElementById('addpoi');
    // Fold the + Point button into the draw control stack (bottom-left); keep it
    // floating top-left if the draw tools failed to load.
    const drawCtlEl = map.getContainer().querySelector('.hwrt-draw-ctl');
    addBtn.classList.remove('hidden');
    if (drawCtlEl) {
      addBtn.className = '';
      drawCtlEl.insertBefore(addBtn, drawCtlEl.querySelector('input[type=color]'));
    }
    const poiForm = document.getElementById('poi-form');
    const typeSel = document.getElementById('poi-type');
    const nameEl = document.getElementById('poi-name');
    const errEl = document.getElementById('poi-error');
    let poiMode = false, poiPoint = null;

    for (const [key, t] of Object.entries(HwrtMap.POI_TYPES)) {
      const o = document.createElement('option');
      o.value = key; o.textContent = t.label;
      typeSel.appendChild(o);
    }
    typeSel.value = 'muster_point';

    const setPoiMode = on => {
      poiMode = on;
      addBtn.classList.toggle('bg-amber-700', on);
      map.getContainer().style.cursor = on ? 'crosshair' : '';
      if (!on) { poiForm.classList.add('hidden'); errEl.classList.add('hidden'); }
    };
    addBtn.addEventListener('click', () => setPoiMode(!poiMode));
    map.on('click', e => {
      if (!poiMode || drawCtl?.isActive()) return;
      poiPoint = fromLL(e.latlng);
      document.getElementById('poi-coords').textContent = `E ${poiPoint.e.toFixed(1)}  N ${poiPoint.n.toFixed(1)}  MGA50`;
      if (!nameEl.value) nameEl.value = HwrtMap.POI_TYPES[typeSel.value]?.label || '';
      poiForm.classList.remove('hidden');
    });
    typeSel.addEventListener('change', () => {
      const labels = Object.values(HwrtMap.POI_TYPES).map(t => t.label);
      if (!nameEl.value || labels.includes(nameEl.value)) nameEl.value = HwrtMap.POI_TYPES[typeSel.value].label;
    });
    document.getElementById('poi-cancel').addEventListener('click', () => setPoiMode(false));
    document.getElementById('poi-save').addEventListener('click', async () => {
      errEl.classList.add('hidden');
      const r = await fetch('/api/landmarks', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.csrf, Accept: 'application/json' },
        body: JSON.stringify({ name: nameEl.value, marker_type: typeSel.value, easting: poiPoint.e, northing: poiPoint.n }),
      });
      const j = await r.json().catch(() => ({}));
      if (!r.ok) {
        errEl.textContent = j.message || 'Could not save point.';
        errEl.classList.remove('hidden');
        return;
      }
      cm.addLandmark(j);
      nameEl.value = '';
      setPoiMode(false);
    });

    // --- adjustable entry pin size ---
    let pinSize = +document.getElementById('pinsize').value;
    document.getElementById('pinsize').addEventListener('input', e => {
      pinSize = +e.target.value;
      for (const mk of markers.values()) mk.setIcon(HwrtMap.entryIcon(mk._en, pinSize));
    });

    // --- layers panel hide/show ---
    const hideBtn = document.getElementById('hidelayers');
    const layersPanel = () => map.getContainer().querySelector('.leaflet-control-layers');
    const setLayersHidden = hidden => {
      hideBtn.textContent = hidden ? 'Show layers ▾' : 'Hide layers ▴';
      const p = layersPanel();
      if (p) p.style.display = hidden ? 'none' : '';
    };
    hideBtn.addEventListener('click', () => setLayersHidden(layersPanel()?.style.display !== 'none'));

    document.getElementById('planop').addEventListener('input', e => cm.setPlanOpacity(+e.target.value));
    document.getElementById('reset-view').addEventListener('click', () => cm.home());
    document.getElementById('save-view')?.addEventListener('click', async event => {
      const button = event.currentTarget;
      button.disabled = true;
      try {
        const response = await fetch(mapEl.dataset.saveViewUrl, {
          method: 'POST',
          headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': window.csrf,
          },
          body: JSON.stringify(cm.currentView()),
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(result.message || `HTTP ${response.status}`);
        cm.setDefaultView(result.default_view);
        showNotice('Default site map view saved.', false);
      } catch (error) {
        showNotice(`Could not save the site map view. ${error.message || ''}`, true);
      } finally {
        button.disabled = false;
      }
    });
    map.on('mousemove', e => {
      const { e: E, n: N } = fromLL(e.latlng);
      document.getElementById('coords').textContent = `E ${E.toFixed(1)}  N ${N.toFixed(1)}  MGA50`;
    });

    const canClose = true;
    const markers = new Map();
    const esc = value => String(value ?? '').replace(/[&<>"']/g, ch => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
    })[ch]);

    function popup(en) {
      const el = document.createElement('div');
      el.innerHTML = `<div class="font-mono text-xs text-slate-400">${esc(en.hrw_ref || '')}</div>
        <div class="font-semibold text-base">${esc(en.location)}</div>
        <div class="text-xs">${esc(en.type_display || en.type)} · ${esc(en.area || '—')} · open <b>${fmtElapsed(en.elapsed_s)}</b></div>
        ${en.notes ? `<div class="text-xs mt-1">${esc(en.notes)}</div>` : ''}
        ${en.location_document_url ? `<div class="mt-2"><a href="${esc(en.location_document_url)}" target="_blank" rel="noopener" class="underline font-semibold">Open location PDF${en.location_document_name ? ' — ' + esc(en.location_document_name) : ''}</a></div>` : ''}
        <div class="text-xs text-slate-400 mt-1">${esc(new Date(en.opened_at).toLocaleTimeString('en-AU', {timeZone:'Australia/Perth',hour:'2-digit',minute:'2-digit'}))} · ${esc(en.opened_by || '')}${en.permit_no ? ' · permit ' + esc(en.permit_no) : ''}</div>`;
      if (canClose) {
        const f = document.createElement('form');
        f.method = 'post';
        f.action = `/entries/${en.id}/close`;
        f.className = 'mt-2 flex gap-1';
        f.innerHTML = `<input type="hidden" name="_token" value="${esc(window.csrf)}"><input name="close_note" placeholder="note" class="flex-1 rounded bg-slate-800 border border-slate-600 px-2 py-1 text-xs"><button class="rounded bg-emerald-600 px-3 py-1 text-xs font-semibold">Close</button>`;
        el.appendChild(f);
      }
      return el;
    }

    async function refresh() {
      try {
        const j = await HwrtMap.fetchJson('/api/open', 'Open entries');
        const seen = new Set();
        for (const en of j.entries) {
          seen.add(en.id);
          let mk = markers.get(en.id);
          if (!mk) {
            mk = L.marker(toLL(en.easting, en.northing), {
              icon: HwrtMap.entryIcon(en, pinSize),
              zIndexOffset: 1000,
            }).addTo(pins);
            markers.set(en.id, mk);
          } else {
            mk.setIcon(HwrtMap.entryIcon(en, pinSize));
          }
          mk._en = en;
          mk.bindTooltip(`${en.type_display || en.type} · ${en.location} · ${fmtElapsed(en.elapsed_s)}`, { direction: 'top', offset: [0, -Math.round(pinSize * 1.4)] });
          // Don't replace an open popup: it would wipe a close note being typed.
          if (!mk.isPopupOpen()) mk.bindPopup(popup(en));
        }
        for (const [id, mk] of markers) {
          if (!seen.has(id)) {
            mk.remove();
            markers.delete(id);
          }
        }
        document.getElementById('count').textContent = `${j.entries.length} open`;
      } catch (error) {
        console.error('HWRT map: open entries unavailable', error);
        window.hwrtReportError?.('map-open-entries', error.message || 'Open entries refresh failed', {
          stack: error.stack || null,
        });
        showNotice('Map loaded, but open entries could not be refreshed.', false);
      }
    }

    await refresh();
    setInterval(refresh, Number(mapEl.dataset.pollSeconds || 15) * 1000);

    const focus = new URLSearchParams(location.search);
    if (focus.get('e') && focus.get('n')) cm.focus(+focus.get('e'), +focus.get('n'), 2);
  } catch (error) {
    console.error('HWRT map failed to initialise', error);
    window.hwrtReportError?.('map-init', error.message || 'Map failed to initialise', {
      stack: error.stack || null,
    });
    mapEl.dataset.hwrtMapState = 'error';
    showNotice('Map imagery could not be loaded. ' + (error.message || ''), true);
  }
})();
