/* HwrtMapUtil: helpers shared by the HWRT map modules (hwrt-map-vectors, hwrt-map-markers,
 * hwrt-map). No Leaflet coordinates are built here; those go through HwrtGeo. */
window.HwrtMapUtil = (function () {
  const esc = value => String(value ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
  const title = value => String(value || '').replace(/[_-]+/g, ' ').replace(/\b\w/g, ch => ch.toUpperCase());

  function ensureStyles() {
    if (document.getElementById('hwrt-map-styles')) return;
    const s = document.createElement('style');
    s.id = 'hwrt-map-styles';
    s.textContent = `
      .hwrt-ga-label { background: rgba(15,23,42,.82); border: none; box-shadow: none; color: #d9f99d;
        font-weight: 800; font-size: 13px; text-shadow: 0 0 4px #000, 0 0 2px #000, 0 1px 2px #000;
        padding: 1px 6px; border-radius: 3px; white-space: nowrap; }
      .hwrt-ga-label::before { display: none; }
      .hwrt-road-label { background: rgba(226,232,240,.9); color: #0f172a; font-weight: 800;
        font-size: 12px; padding: 1px 6px; border-radius: 3px; white-space: nowrap; pointer-events: none; }
      .hwrt-label-hit div { pointer-events: auto; cursor: move; }
      .hwrt-poi { display: flex; align-items: center; justify-content: center; width: 18px; height: 18px;
        border-radius: 50%; border: 2px solid #0f172a; color: #fff; font-weight: 800; font-size: 10px;
        box-shadow: 0 0 3px rgba(0,0,0,.6); }
    `;
    document.head.appendChild(s);
  }

  function hostFor(el) {
    return typeof el === 'string' ? document.getElementById(el) : el;
  }

  function notify(host, type, message, error = null) {
    if (!host) return;
    const detail = { message, error: error ? String(error.message || error) : null };
    host.dispatchEvent(new CustomEvent(`hwrt:${type}`, { detail }));

    if ((type === 'warning' || type === 'error') && window.hwrtReportError) {
      window.hwrtReportError(`map-${type}`, message, {
        stack: error?.stack || null,
        context: {
          map_element: host.id || null,
          detail_error: detail.error,
        },
      });
    }
  }

  async function fetchJson(url, label = 'Request') {
    const response = await fetch(url, { headers: { Accept: 'application/json' } });
    if (!response.ok) {
      throw new Error(`${label} failed (HTTP ${response.status})`);
    }
    try {
      return await response.json();
    } catch (error) {
      throw new Error(`${label} returned invalid JSON`);
    }
  }

  function validExtent(extent) {
    return extent
      && Number.isFinite(Number(extent.xmin))
      && Number.isFinite(Number(extent.xmax))
      && Number.isFinite(Number(extent.ymin))
      && Number.isFinite(Number(extent.ymax))
      && Number(extent.xmax) > Number(extent.xmin)
      && Number(extent.ymax) > Number(extent.ymin);
  }

  function validView(view, extent) {
    if (!view) return null;
    const easting = Number(view.easting);
    const northing = Number(view.northing);
    const zoom = Number(view.zoom);
    if (!Number.isFinite(easting) || !Number.isFinite(northing) || !Number.isFinite(zoom)) return null;
    if (validExtent(extent)) {
      const margin = 500;
      if (easting < Number(extent.xmin) - margin || easting > Number(extent.xmax) + margin
        || northing < Number(extent.ymin) - margin || northing > Number(extent.ymax) + margin) return null;
    }
    return { easting, northing, zoom };
  }

  function readStoredView(storageKey, extent) {
    if (!storageKey) return null;
    try {
      return validView(JSON.parse(localStorage.getItem(storageKey) || 'null'), extent);
    } catch {
      return null;
    }
  }

  function writeStoredView(storageKey, view) {
    if (!storageKey) return;
    try {
      localStorage.setItem(storageKey, JSON.stringify(view));
    } catch {
      return;
    }
  }

  return { esc, title, ensureStyles, hostFor, notify, fetchJson, validExtent, validView, readStoredView, writeStoredView };
})();
