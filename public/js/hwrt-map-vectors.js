/* HwrtMapVectors: the HWRT map's vector layers (site areas, named infrastructure, roads,
 * GA sectors) and the draggable labels used by sectors and road labels.
 * Coordinates go through HwrtGeo; GeoJSON features are [easting, northing]. */
window.HwrtMapVectors = (function () {
  const { toLL, fromLL, coordsToLatLng } = window.HwrtGeo;
  const { esc } = window.HwrtMapUtil;
  const coords = { coordsToLatLng };

  /* Per-browser label positions for sectors and road labels; when unset the label
   * sits on its original anchor (sector centre / landmark point). Dragging a label
   * moves only the label — the underlying feature never moves. */
  const LABEL_KEY = 'hwrt-label-pos-v1';
  const labelPos = () => { try { return JSON.parse(localStorage.getItem(LABEL_KEY)) || {}; } catch { return {}; } };

  function draggableLabel(key, ll, name, cls, extraTransform = '', extraCss = '') {
    const saved = labelPos()[key];
    const mk = L.marker(saved ? toLL(saved[0], saved[1]) : ll, {
      icon: L.divIcon({
        className: 'hwrt-label-hit', iconSize: [0, 0], iconAnchor: [0, 0],
        html: `<div class="${cls}" style="transform:translate(-50%,-50%) ${extraTransform};transform-origin:center;${extraCss}">${esc(name)}</div>`,
      }),
      draggable: true, keyboard: false, zIndexOffset: 600,
    });
    mk.on('dragend', () => {
      const { e, n } = fromLL(mk.getLatLng());
      const pos = labelPos();
      pos[key] = [e, n];
      try { localStorage.setItem(LABEL_KEY, JSON.stringify(pos)); } catch { /* storage unavailable */ }
    });
    return mk;
  }

  const areaStyle = f => ({
    color: f.properties.colour || '#fff',
    weight: f.properties.kind === 'infrastructure' ? 1 : 2,
    fill: f.properties.kind === 'infrastructure',
    fillOpacity: 0.05,
  });
  const hoverTip = (f, l) => l.bindTooltip(f.properties.name, { sticky: true, direction: 'top' });

  /* Site areas, split into general areas and named infrastructure. Named infrastructure is
   * dense and defaults off; hover tooltip only, toggleable via the layers control. */
  function areaLayers() {
    return {
      areas: L.geoJSON(null, {
        ...coords, style: areaStyle, onEachFeature: hoverTip,
        filter: f => f.properties.kind !== 'infrastructure',
      }),
      infraAreas: L.geoJSON(null, {
        ...coords, style: areaStyle, onEachFeature: hoverTip,
        filter: f => f.properties.kind === 'infrastructure',
      }),
    };
  }

  function roadLayer(styling = {}) {
    return L.geoJSON(null, {
      ...coords,
      style: f => ({
        color: styling.road || f.properties.colour || '#e2e8f0',
        weight: 1.5,
        fill: false,
      }),
      onEachFeature: hoverTip,
    });
  }

  /* GA sectors: outlined polygons with a draggable name label at each sector's centre. */
  function sectorLayer(styling = {}) {
    const sectors = L.geoJSON(null, {
      ...coords,
      style: f => ({
        color: styling.ga || f.properties.colour || '#38bdf8',
        weight: 3,
        fill: true,
        fillOpacity: Number.isFinite(Number(f.properties.fill_opacity)) ? Number(f.properties.fill_opacity) : 0.08,
      }),
      onEachFeature: (f, l) => draggableLabel(
        `sector:${f.properties.name}`, l.getBounds().getCenter(), f.properties.name, 'hwrt-ga-label',
        '', `color:${styling.ga || f.properties.colour || '#d9f99d'}`
      ).addTo(sectors),
    });
    return sectors;
  }

  /* /api/areas returns roads and other areas in one collection; roads get their own layer. */
  function splitAreas(gj) {
    const features = Array.isArray(gj.features) ? gj.features : [];
    return {
      roads: { ...gj, features: features.filter(f => f?.properties?.kind === 'road') },
      others: { ...gj, features: features.filter(f => f?.properties?.kind !== 'road') },
    };
  }

  return { draggableLabel, areaLayers, roadLayer, sectorLayer, splitAreas };
})();
