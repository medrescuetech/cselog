/* HWRT map: Leaflet on CRS.Simple where 1 unit = 1 m of MGA50 (EPSG:28350).
 * All coordinate conversion goes through HwrtGeo (hwrt-geo.js). Layers come from the sitemap
 * manifest (/api/layers). This file builds the base map (rasters, view, layers control) and
 * wires in the modules it depends on, which load before it (see partials/map-assets):
 *   hwrt-map-util.js     shared helpers (fetching, validation, notices, styles)
 *   hwrt-map-vectors.js  site areas, roads, GA sectors, draggable labels
 *   hwrt-map-markers.js  landmarks, points of interest, open-entry pins */
window.HwrtMap = (function () {
  const { toLL, fromLL, extentBounds } = window.HwrtGeo;
  const { ensureStyles, hostFor, notify, fetchJson, validExtent, validView, readStoredView, writeStoredView } = window.HwrtMapUtil;
  const Vectors = window.HwrtMapVectors;
  const Markers = window.HwrtMapMarkers;
  const Z = { imagery: 10, prints: 20, plan: 30 };

  async function create(el, opts = {}) {
    ensureStyles();
    const host = hostFor(el);
    if (!host) throw new Error('Map container was not found.');
    host.dataset.hwrtMapState = 'loading';
    host.dataset.hwrtBasemap = 'loading';

    if (!window.L) {
      host.dataset.hwrtMapState = 'error';
      throw new Error('Leaflet did not load. Check network/CDN access.');
    }

    const m = opts.manifest || await fetchJson('/api/layers', 'Map manifest');
    const styling = m.styling || {};
    if (!m || !Array.isArray(m.rasters) || !m.rasters.length || !validExtent(m.extent)) {
      host.dataset.hwrtMapState = 'error';
      throw new Error('Map manifest does not contain usable raster data.');
    }

    const preferred = m.rasters.find(r => r.id && r.id.startsWith('site-cf') && r.default_visible)
      || m.rasters.find(r => r.default_visible)
      || m.rasters[0];

    if (!preferred || !validExtent(preferred.extent)) {
      host.dataset.hwrtMapState = 'error';
      throw new Error('No usable default raster was found in the map manifest.');
    }

    const ext = m.extent;
    const map = L.map(host, {
      crs: L.CRS.Simple,
      minZoom: -5,
      maxZoom: 6,
      zoomSnap: 0.25,
      attributionControl: false,
      maxBounds: extentBounds(ext, 300),
      maxBoundsViscosity: 0.8,
      ...(opts.leaflet || {}),
    });

    const overlays = {};
    const plan = [];
    const rasterById = new Map();

    for (const r of m.rasters) {
      if (opts.skipPrints && r.group === 'prints') continue;
      if (!r.url || !validExtent(r.extent)) {
        notify(host, 'warning', `Skipped invalid map layer: ${r.title || r.id || 'unnamed layer'}`);
        continue;
      }

      const ov = L.imageOverlay(r.url, extentBounds(r.extent), {
        opacity: Number.isFinite(Number(r.opacity)) ? Number(r.opacity) : 1,
        zIndex: Z[r.group] || 25,
        className: r.group === 'imagery' && !String(r.id || '').startsWith('basemap') ? 'hwrt-nodata-black' : '',
      });

      rasterById.set(r.id, ov);
      ov.on('error', () => {
        const primary = r.id === preferred.id;
        if (primary) host.dataset.hwrtBasemap = 'error';
        notify(host, primary ? 'error' : 'warning',
          primary
            ? 'Map imagery could not be loaded.'
            : `Map layer could not be loaded: ${r.title || r.id}`);
      });
      if (r.id === preferred.id) {
        ov.on('load', () => {
          host.dataset.hwrtBasemap = 'loaded';
          notify(host, 'ready', 'Map imagery loaded.');
        });
      }

      if (r.default_visible) ov.addTo(map);
      if (r.group === 'plan') plan.push(ov);
      overlays[r.title || r.id] = ov;
    }

    const preferredOverlay = rasterById.get(preferred.id);
    if (!preferredOverlay) {
      host.dataset.hwrtMapState = 'error';
      throw new Error('The preferred raster could not be created.');
    }
    if (!map.hasLayer(preferredOverlay)) preferredOverlay.addTo(map);

    // Critical ordering: position the viewport before any optional API request can fail.
    const preferredBounds = extentBounds(preferred.extent);
    const viewStorageKey = opts.viewKey ? `hwrt.map.view.${opts.viewKey}` : null;
    let siteDefaultView = validView(m.default_view, ext);
    map.fitBounds(preferredBounds);
    const initialView = readStoredView(viewStorageKey, ext) || siteDefaultView;
    if (initialView) map.setView(toLL(initialView.easting, initialView.northing), initialView.zoom);
    host.dataset.hwrtMapState = 'basemap-positioned';
    requestAnimationFrame(() => map.invalidateSize({ pan: false }));

    // Optional layers exist immediately so the basemap remains usable if their APIs fail.
    const { areas, infraAreas } = Vectors.areaLayers();
    if (opts.areas !== false) areas.addTo(map);
    overlays['Areas & structures'] = areas;
    overlays['Named infrastructure'] = infraAreas;

    const roads = Vectors.roadLayer(styling);
    if (opts.roads !== false) roads.addTo(map);
    overlays['Site C roads'] = roads;

    let layerControl = null;
    const markerGroups = new Map();
    const staticGroup = (name, visible = true) => {
      if (!markerGroups.has(name)) {
        const group = L.layerGroup();
        if (visible && opts.landmarks !== false) group.addTo(map);
        markerGroups.set(name, group);
        overlays[name] = group;
        if (layerControl) layerControl.addOverlay(group, name);
      }
      return markerGroups.get(name);
    };
    for (const [name, visible] of Markers.STATIC_GROUPS) staticGroup(name, visible);

    const sectors = Vectors.sectorLayer(styling);
    if (opts.sectors !== false) sectors.addTo(map);
    overlays['Map sectors'] = sectors;

    const pins = L.layerGroup().addTo(map);
    overlays['Open entries'] = pins;

    if (opts.layerControl !== false) {
      layerControl = L.control.layers(null, overlays, { collapsed: opts.collapsed ?? true }).addTo(map);
    }

    const addLandmark = Markers.landmarkRenderer({ groupFor: staticGroup, poiDelete: !!opts.poiDelete });

    let suppressViewSave = false;
    const currentView = () => {
      const centre = fromLL(map.getCenter());
      return {
        easting: Number(centre.e.toFixed(3)),
        northing: Number(centre.n.toFixed(3)),
        zoom: Number(map.getZoom().toFixed(3)),
      };
    };
    const api = {
      map,
      pins,
      overlays,
      markerGroups,
      sectors,
      roads,
      addLandmark,
      toLL,
      fromLL,
      manifest: m,
      preferredRaster: preferred,
      defaultView: siteDefaultView,
      currentView,
      setDefaultView: view => {
        siteDefaultView = validView(view, ext);
        api.defaultView = siteDefaultView;
      },
      setPlanOpacity: v => plan.forEach(l => l.setOpacity(v)),
      focus: (e, n, zoom = 1) => map.setView(toLL(e, n), zoom),
      home: () => {
        if (viewStorageKey) {
          suppressViewSave = true;
          try {
            localStorage.removeItem(viewStorageKey);
          } catch {
          }
        }
        if (siteDefaultView) map.setView(toLL(siteDefaultView.easting, siteDefaultView.northing), siteDefaultView.zoom);
        else map.fitBounds(preferredBounds);
        setTimeout(() => { suppressViewSave = false; }, 400);
      },
      optionalReady: null,
    };
    if (viewStorageKey) {
      map.on('moveend', () => {
        if (!suppressViewSave) writeStoredView(viewStorageKey, currentView());
      });
    }

    // Useful for diagnostics and browser acceptance tests; no application state depends on it.
    host._hwrtMapApi = api;

    const optionalLoads = [];

    if (opts.areas !== false || opts.roads !== false) {
      optionalLoads.push(
        fetchJson('/api/areas', 'Site areas')
          .then(gj => {
            const { roads: roadData, others } = Vectors.splitAreas(gj);
            if (opts.areas !== false) { areas.addData(others); infraAreas.addData(others); }
            if (opts.roads !== false) roads.addData(roadData);
          })
          .catch(error => {
            console.error('HWRT map: areas unavailable', error);
            notify(host, 'warning', 'Map loaded, but site areas could not be loaded.', error);
            throw error;
          })
      );
    }

    if (opts.landmarks !== false) {
      optionalLoads.push(
        fetchJson('/api/landmarks', 'Landmarks')
          .then(rows => { for (const lm of rows) addLandmark(lm); })
          .catch(error => {
            console.error('HWRT map: landmarks unavailable', error);
            notify(host, 'warning', 'Map loaded, but map markers are unavailable.', error);
            throw error;
          })
      );
    }

    if (opts.sectors !== false) {
      optionalLoads.push(
        fetchJson('/api/map-sectors', 'Map sectors')
          .then(gj => sectors.addData(gj))
          .catch(error => {
            console.error('HWRT map: sectors unavailable', error);
            notify(host, 'warning', 'Map loaded, but map sectors are unavailable.', error);
            throw error;
          })
      );
    }

    api.optionalReady = Promise.allSettled(optionalLoads);
    return api;
  }

  return { create, entryIcon: Markers.entryIcon, POI_TYPES: Markers.POI_TYPES, toLL, fromLL, fetchJson };
})();