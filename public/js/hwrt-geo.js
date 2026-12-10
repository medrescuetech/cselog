/* HwrtGeo: the only place that converts MGA50 (EPSG:28350) metres to Leaflet coordinates.
 *
 * Maps run on L.CRS.Simple with 1 unit = 1 m: lat = northing, lng = easting.
 * CRS.Simple's transformation (1, 0, -1, 0) already draws increasing lat up the screen,
 * so northing must NOT be negated (doing so mirrors every vector about each raster's centre
 * while image overlays still look correct).
 *
 * Every map file must convert through these helpers; tests/Feature/MapCoordinateGuardTest.php
 * fails if Leaflet coordinates are built anywhere else, and tests/Browser/map.spec.js checks
 * the result against each raster's world-file pixel grid. */
window.HwrtGeo = (function () {
  const toLL = (e, n) => L.latLng(Number(n), Number(e));
  const fromLL = ll => ({ e: ll.lng, n: ll.lat });

  /* Bounds for a manifest extent {xmin, ymin, xmax, ymax}, optionally padded by `pad` metres. */
  const extentBounds = (extent, pad = 0) => L.latLngBounds(
    toLL(Number(extent.xmin) - pad, Number(extent.ymin) - pad),
    toLL(Number(extent.xmax) + pad, Number(extent.ymax) + pad)
  );

  /* GeoJSON option: coordinates in features are [easting, northing]. */
  const coordsToLatLng = c => toLL(c[0], c[1]);

  return { toLL, fromLL, extentBounds, coordsToLatLng };
})();
