/* HwrtMapMarkers: how the HWRT map draws landmark rows (markers, road labels, points of
 * interest) and open-entry pins. Coordinates go through HwrtGeo. */
window.HwrtMapMarkers = (function () {
  const { toLL } = window.HwrtGeo;
  const { esc, title } = window.HwrtMapUtil;
  const { draggableLabel } = window.HwrtMapVectors;

  /* Point-of-interest mini-dots, keyed on landmark marker_type. Defined once in
   * App\Models\Landmark::POI_TYPES and passed in by partials/map-assets. */
  const POI_TYPES = window.HwrtPoiTypes || {};

  /* Marker groups that always exist in the layers control: [name, visible by default]. */
  const STATIC_GROUPS = [
    ['Landmarks', true], ['Road labels', true], ['Muster points', true],
    ['Emergency markers', true], ['Points of interest', true], ['Infrastructure labels', false],
  ];

  const markerGroupName = row => {
    if (row.marker_type === 'road_label') return 'Road labels';
    if (row.marker_type === 'muster_point') return 'Muster points';
    if (row.marker_type === 'emergency') return 'Emergency markers';
    if (POI_TYPES[row.marker_type]) return 'Points of interest';
    const category = String(row.category || '').trim().toLowerCase();
    if (category === 'infrastructure') return 'Infrastructure labels';
    return category && category !== 'landmark' ? title(category) : 'Landmarks';
  };

  /* Returns addLandmark(lm), which renders one landmark row into its group:
   * road labels draw only their text pill, POI types draw an 18px glyph dot, everything
   * else keeps the circleMarker + optional rotated label.
   * `groupFor(name)` returns (creating if needed) the layer group for a group name;
   * `poiDelete` adds a "Remove point" popup to user-placed points. */
  function landmarkRenderer({ groupFor, poiDelete = false }) {
    return function addLandmark(lm) {
      const typeKey = String(lm.marker_type || '');
      const point = toLL(lm.easting, lm.northing);
      const group = groupFor(markerGroupName(lm));
      const colour = /^#[0-9a-f]{6}$/i.test(String(lm.colour || '')) ? lm.colour : '#ff5f1f';

      if (typeKey === 'road_label') {
        if (lm.label_visible) {
          const rotation = Number(lm.rotation_deg) || 0;
          draggableLabel(`road_label:${lm.name}`, point, lm.name, 'hwrt-road-label', rotation ? `rotate(${rotation}deg)` : '')
            .addTo(group);
        }
        return null;
      }

      const poiType = POI_TYPES[typeKey];
      let marker;
      if (poiType) {
        const bg = /^#[0-9a-f]{6}$/i.test(String(lm.colour || '')) ? lm.colour : poiType.colour;
        marker = L.marker(point, {
          icon: L.divIcon({
            className: '',
            iconSize: [18, 18],
            iconAnchor: [9, 9],
            popupAnchor: [0, -10],
            html: `<div class="hwrt-poi" style="background:${bg};${poiType.small ? 'font-size:7px;' : ''}">${poiType.glyph}</div>`,
          }),
          zIndexOffset: 500,
        }).bindTooltip(esc(lm.name), { direction: 'top' });
      } else {
        marker = L.circleMarker(point, {
          radius: 4,
          color: '#fff',
          weight: 1.5,
          fillColor: colour,
          fillOpacity: 1,
        }).bindTooltip(`${lm.name}${lm.category ? ` · ${title(lm.category)}` : ''}`, { direction: 'top' });
      }
      marker.addTo(group);

      if (poiDelete && lm.id && String(lm.source || '') === 'user') {
        marker.bindPopup(`<div><b>${esc(lm.name)}</b><br><button type="button" data-del style="margin-top:6px;background:#991b1b;color:#fff;border:none;border-radius:6px;padding:4px 10px;cursor:pointer">Remove point</button></div>`);
        marker.on('popupopen', e => {
          e.popup.getElement().querySelector('[data-del]')?.addEventListener('click', async () => {
            const r = await fetch(`/api/landmarks/${lm.id}`, {
              method: 'DELETE',
              headers: { 'X-CSRF-TOKEN': window.csrf, Accept: 'application/json' },
            });
            if (r.ok) marker.remove();
          });
        });
      }

      if (lm.label_visible) {
        const rotation = Number(lm.rotation_deg) || 0;
        const icon = L.divIcon({
          className: '',
          iconSize: [0, 0],
          iconAnchor: [0, 0],
          html: `<div style="transform:translate(-50%,-135%) rotate(${rotation}deg);transform-origin:center;color:${colour};font:700 12px/1.1 system-ui,sans-serif;text-shadow:0 1px 3px #000,0 0 4px #000;white-space:nowrap;pointer-events:none">${esc(lm.name)}</div>`,
        });
        L.marker(point, { icon, interactive: false }).addTo(group);
      }

      return marker;
    };
  }

  /* Pin for an open entry: coloured by work type, ring by age band, dashed if ad-hoc location.
   * `size` is the pin width in px — smaller pins make dense areas easier to read. */
  function entryIcon(en, size = 24) {
    const w = size;
    const h = Math.round(size * 1.4);
    const ring = en.band === 'red' ? '#ef4444' : en.band === 'amber' ? '#f59e0b' : '#ffffff';
    const dash = en.location_id ? '' : 'stroke-dasharray:3 2;';
    return L.divIcon({
      className: 'hwrt-pin',
      iconSize: [w, h],
      iconAnchor: [w / 2, h - 2],
      popupAnchor: [0, -h + 4],
      html: `<svg width="${w}" height="${h}" viewBox="0 0 30 42"><path d="M15 41 C15 41 2 24 2 15 A13 13 0 0 1 28 15 C28 24 15 41 15 41Z" fill="${en.colour}" stroke="${ring}" stroke-width="3" style="${dash}"/><circle cx="15" cy="15" r="5" fill="#fff"/></svg>`,
    });
  }

  return { POI_TYPES, STATIC_GROUPS, markerGroupName, landmarkRenderer, entryIcon };
})();
