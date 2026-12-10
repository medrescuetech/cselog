const { test, expect } = require('@playwright/test');

const bootstrapPassword = process.env.HWRT_ADMIN_PASSWORD;
if (!bootstrapPassword || bootstrapPassword.length < 16) {
  throw new Error('Set HWRT_ADMIN_PASSWORD to the CI-only bootstrap secret.');
}

const rotatedPassword = 'HwrtBrowserPass123!';

/* The first login rotates the bootstrap password; later tests (or retried workers) use the new one. */
async function login(page) {
  for (const password of [rotatedPassword, bootstrapPassword]) {
    await page.goto('/login');
    await page.getByLabel('Username or email').fill('admin');
    await page.getByLabel('Password').fill(password);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await page.waitForLoadState('load');
    const path = new URL(page.url()).pathname;
    if (path === '/board') return;
    if (path === '/password/change') {
      await page.locator('[name="current_password"]').fill(password);
      await page.locator('[name="password"]').fill(rotatedPassword);
      await page.locator('[name="password_confirmation"]').fill(rotatedPassword);
      await Promise.all([
        page.waitForURL('**/board'),
        page.getByRole('button', { name: 'Update password' }).click(),
      ]);
      return;
    }
  }
  throw new Error('Could not sign in with the bootstrap or rotated admin password.');
}

function localPath(response, path) {
  try {
    return new URL(response.url()).pathname === path;
  } catch {
    return false;
  }
}

/* Ground truth for "is this drawn in the right place": the reference raster's own pixel grid.
 * A north-up world-file image has easting xmin at its left edge and northing ymax at its top
 * edge, so any MGA50 point has one correct screen position over the rendered <img>. This is
 * independent of HwrtGeo, so a broken conversion (e.g. negated northing, which mirrors every
 * vector about the raster centre) fails here even though the imagery itself still looks right. */
const MAX_ERROR_PX = 3;

/* Screen position of an MGA50 point on a north-up raster drawn at `rect` (Node side). */
function imageGrid(rect, extent) {
  const w = extent.xmax - extent.xmin;
  const h = extent.ymax - extent.ymin;
  return {
    metresPerPx: w / rect.width,
    toScreen: (e, n) => ({
      x: rect.left + ((e - extent.xmin) / w) * rect.width,
      y: rect.top + ((extent.ymax - n) / h) * rect.height,
    }),
  };
}

/* Runs in the page. Measures every kind of drawn feature against the reference raster grid. */
function measureRegistration({ source, sampleLandmarks }) {
  const viewer = source === 'viewer';
  const api = viewer ? window.sitemapViewer : document.getElementById(source)._hwrtMapApi;
  const raster = viewer
    ? api.manifest.rasters.find(r => r.id.startsWith('site-cf') && r.default_visible)
    : api.preferredRaster;
  const overlay = viewer ? api.groups.imagery[raster.title] : api.overlays[raster.title || raster.id];
  const host = api.map.getContainer().getBoundingClientRect();
  const extent = raster.extent;

  const r = overlay.getElement().getBoundingClientRect();
  const w = extent.xmax - extent.xmin;
  const h = extent.ymax - extent.ymin;
  const grid = (e, n) => ({ x: r.left + ((e - extent.xmin) / w) * r.width, y: r.top + ((extent.ymax - n) / h) * r.height });
  const onScreen = (e, n) => {
    const p = api.map.latLngToContainerPoint(api.toLL(e, n));
    return { x: host.left + p.x, y: host.top + p.y };
  };
  const inView = rect => rect.left >= host.left && rect.right <= host.right && rect.top >= host.top && rect.bottom <= host.bottom;
  const err = (a, b) => Math.max(Math.abs(a.x - b.x), Math.abs(a.y - b.y));

  const out = { raster: raster.id, aspectError: Math.abs((r.width / r.height) / (w / h) - 1), points: [], vectors: [], markers: [] };

  // 1. Conversion: inset corners of the raster plus an off-centre point (mirroring is zero at the centre).
  for (const [fx, fy] of [[0.15, 0.15], [0.85, 0.15], [0.15, 0.85], [0.85, 0.85], [0.3, 0.7]]) {
    const e = extent.xmin + fx * w;
    const n = extent.ymin + fy * h;
    out.points.push({ e, n, error: err(onScreen(e, n), grid(e, n)) });
  }

  // 2. Rendered polygons/lines: SVG path bounding box vs the feature's coordinate bounding box.
  const layers = [];
  if (viewer) {
    for (const group of Object.values(api.groups.vectors)) if (api.map.hasLayer(group)) layers.push(group);
  } else {
    for (const group of [api.sectors, api.roads]) if (api.map.hasLayer(group)) layers.push(group);
    for (const name of ['Areas & structures']) if (api.map.hasLayer(api.overlays[name])) layers.push(api.overlays[name]);
  }
  for (const group of layers) {
    group.eachLayer(layer => {
      if (!layer._path || !layer.feature) return;
      const rect = layer._path.getBoundingClientRect();
      if (!rect.width || !rect.height || !inView(rect)) return;
      const xs = [];
      const ys = [];
      const walk = c => (typeof c[0] === 'number' ? (xs.push(c[0]), ys.push(c[1])) : c.forEach(walk));
      walk(layer.feature.geometry.coordinates);
      const tl = grid(Math.min(...xs), Math.max(...ys));
      const br = grid(Math.max(...xs), Math.min(...ys));
      const error = Math.max(
        Math.abs(rect.left - tl.x), Math.abs(rect.top - tl.y),
        Math.abs(rect.right - br.x), Math.abs(rect.bottom - br.y),
      );
      out.vectors.push({ name: layer.feature.properties?.name || layer.feature.properties?.RefName || '', error });
    });
  }

  // 3. Point markers: circle-marker centres vs their landmark coordinates from the API.
  if (!viewer && sampleLandmarks) {
    const byName = new Map(sampleLandmarks.map(lm => [lm.name, lm]));
    for (const group of api.markerGroups.values()) {
      if (!api.map.hasLayer(group)) continue;
      group.eachLayer(layer => {
        if (!layer._path || !layer.getTooltip) return;
        const name = String(layer.getTooltip()?.getContent() || '').split(' · ')[0];
        const lm = byName.get(name);
        if (!lm) return;
        const rect = layer._path.getBoundingClientRect();
        if (!inView(rect)) return;
        const centre = { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 };
        out.markers.push({ name, error: err(centre, grid(Number(lm.easting), Number(lm.northing))) });
      });
    }
  }

  return out;
}

function expectRegistered(result) {
  const worst = list => list.reduce((a, b) => (b.error > a.error ? b : a), { error: 0 });
  expect(result.aspectError, `${result.raster} is stretched`).toBeLessThan(0.005);
  expect(result.points.length).toBeGreaterThan(0);
  for (const kind of ['points', 'vectors', 'markers']) {
    const w = worst(result[kind]);
    expect(w.error, `${kind}: worst error ${w.error.toFixed(1)} px at ${JSON.stringify(w)}`).toBeLessThanOrEqual(MAX_ERROR_PX);
  }
}

async function fitReferenceRaster(locator) {
  await locator.evaluate(el => new Promise(resolve => {
    const api = el._hwrtMapApi;
    api.map.once('moveend', () => setTimeout(resolve, 100));
    api.map.fitBounds(HwrtGeo.extentBounds(api.preferredRaster.extent), { animate: false });
    setTimeout(resolve, 1000);
  }));
}

test('map features are drawn where their MGA50 coordinates say', async ({ page }) => {
  await login(page);
  await page.goto('/map');

  const map = page.locator('#map');
  await expect(map).toHaveAttribute('data-hwrt-basemap', 'loaded', { timeout: 45_000 });
  await map.evaluate(el => el._hwrtMapApi.optionalReady);
  await fitReferenceRaster(map);

  const landmarks = await page.evaluate(() => fetch('/api/landmarks').then(r => r.json()));
  const result = await page.evaluate(measureRegistration, { source: 'map', sampleLandmarks: landmarks });

  expect(result.vectors.length, 'no GA sectors, roads or areas were measured').toBeGreaterThanOrEqual(3);
  expect(result.markers.length, 'no landmark markers were measured').toBeGreaterThanOrEqual(1);
  expectRegistered(result);

  // Cursor readout (fromLL) reports the coordinates under the mouse.
  const probe = result.points[4];
  const img = await map.evaluate(el => {
    const api = el._hwrtMapApi;
    const r = api.overlays[api.preferredRaster.title].getElement().getBoundingClientRect();
    return { rect: { left: r.left, top: r.top, width: r.width, height: r.height }, extent: api.preferredRaster.extent };
  });
  const grid = imageGrid(img.rect, img.extent);
  const screen = grid.toScreen(probe.e, probe.n);
  await page.mouse.move(screen.x, screen.y);
  const readout = await page.locator('#coords').textContent();
  const [, e, n] = readout.match(/E\s+([\d.]+)\s+N\s+([\d.]+)/);
  const tolerance = grid.metresPerPx * MAX_ERROR_PX;
  expect(Math.abs(Number(e) - probe.e), `cursor easting ${readout}`).toBeLessThanOrEqual(tolerance);
  expect(Math.abs(Number(n) - probe.n), `cursor northing ${readout}`).toBeLessThanOrEqual(tolerance);
});

test('standalone sitemap viewer draws vectors where their coordinates say', async ({ page }) => {
  await page.goto('/sitemap/viewer.html');
  await page.waitForFunction(() => window.sitemapViewer, null, { timeout: 45_000 });
  await page.waitForTimeout(500);

  const result = await page.evaluate(measureRegistration, { source: 'viewer' });
  expect(result.vectors.length, 'no viewer vectors were measured').toBeGreaterThanOrEqual(1);
  expectRegistered(result);
});

test('map visibly renders current site imagery', async ({ page }, testInfo) => {
  const consoleErrors = [];
  const pageErrors = [];
  const failedLocalRequests = [];

  page.on('console', msg => {
    if (msg.type() === 'error') consoleErrors.push(msg.text());
  });
  page.on('pageerror', error => pageErrors.push(String(error)));
  page.on('requestfailed', request => {
    const url = request.url();
    if (url.includes('127.0.0.1:8000') || url.includes('/sitemap/')) {
      failedLocalRequests.push(`${url}: ${request.failure()?.errorText || 'failed'}`);
    }
  });

  await login(page);

  const layersResponse = page.waitForResponse(r => localPath(r, '/api/layers'));
  const areasResponse = page.waitForResponse(r => localPath(r, '/api/areas'));
  const landmarksResponse = page.waitForResponse(r => localPath(r, '/api/landmarks'));
  const openResponse = page.waitForResponse(r => localPath(r, '/api/open'));
  const rasterResponse = page.waitForResponse(r => r.url().includes('/sitemap/imagery/site-cf-2026-09-14_L17_0.25m.jpg'));

  await page.goto('/map');

  const responses = await Promise.all([
    layersResponse,
    areasResponse,
    landmarksResponse,
    openResponse,
    rasterResponse,
  ]);
  for (const response of responses) {
    expect(response.ok(), `${response.url()} returned HTTP ${response.status()}`).toBeTruthy();
  }

  const map = page.locator('#map');
  await expect(map).toHaveAttribute('data-hwrt-basemap', 'loaded', { timeout: 45_000 });

  const dimensions = await map.boundingBox();
  expect(dimensions).not.toBeNull();
  expect(dimensions.width).toBeGreaterThan(800);
  expect(dimensions.height).toBeGreaterThan(500);

  const imageState = await page.locator('#map img.leaflet-image-layer').evaluateAll(images => {
    const mapRect = document.getElementById('map').getBoundingClientRect();
    return {
      count: images.length,
      loaded: images.filter(img => img.complete && img.naturalWidth > 0 && img.naturalHeight > 0).length,
      intersecting: images.filter(img => {
        const r = img.getBoundingClientRect();
        return img.complete
          && img.naturalWidth > 0
          && r.right > mapRect.left
          && r.left < mapRect.right
          && r.bottom > mapRect.top
          && r.top < mapRect.bottom;
      }).length,
    };
  });

  expect(imageState.count).toBeGreaterThan(0);
  expect(imageState.loaded).toBeGreaterThan(0);
  expect(imageState.intersecting).toBeGreaterThan(0);

  const centre = await map.evaluate(el => {
    const api = el._hwrtMapApi;
    const c = api.fromLL(api.map.getCenter());
    return { easting: c.e, northing: c.n };
  });

  expect(centre.easting).toBeGreaterThanOrEqual(475775.5866);
  expect(centre.easting).toBeLessThanOrEqual(477002.9044);
  expect(centre.northing).toBeGreaterThanOrEqual(7717771.1393);
  expect(centre.northing).toBeLessThanOrEqual(7719644.4138);

  await page.locator('#planop').evaluate(el => {
    el.value = '0';
    el.dispatchEvent(new Event('input', { bubbles: true }));
  });
  await page.waitForTimeout(250);
  await map.screenshot({ path: testInfo.outputPath('map-render.png') });

  expect(failedLocalRequests, failedLocalRequests.join('\n')).toEqual([]);
  expect(pageErrors, pageErrors.join('\n')).toEqual([]);
  expect(consoleErrors, consoleErrors.join('\n')).toEqual([]);
});

test('Control Room pin stays aligned between imagery and plan', async ({ page }, testInfo) => {
  await login(page);

  const controlRoom = await page.evaluate(async () => {
    const response = await fetch('/api/landmarks', { headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error(`Landmarks HTTP ${response.status}`);
    const rows = await response.json();
    return rows.find(row => /control room/i.test(row.name));
  });

  expect(controlRoom, 'Control Room landmark was not imported from the sitemap').toBeTruthy();

  await page.goto('/log');
  await page.getByRole('button', { name: /New location \(drop a pin\)/ }).click();

  const pinMap = page.locator('#pinmap');
  await expect(pinMap).toHaveAttribute('data-hwrt-basemap', 'loaded', { timeout: 45_000 });

  await pinMap.evaluate((el, landmark) => new Promise(resolve => {
    const api = el._hwrtMapApi;
    let resolved = false;
    const done = () => {
      if (resolved) return;
      resolved = true;
      resolve();
    };
    api.map.once('moveend', done);
    api.focus(Number(landmark.easting), Number(landmark.northing), 2);
    setTimeout(done, 750);
  }), controlRoom);

  const clickPoint = await pinMap.evaluate((el, landmark) => {
    const api = el._hwrtMapApi;
    const point = api.map.latLngToContainerPoint(
      api.toLL(Number(landmark.easting), Number(landmark.northing))
    );
    const rect = el.getBoundingClientRect();
    return { x: rect.left + point.x, y: rect.top + point.y };
  }, controlRoom);

  await page.mouse.click(clickPoint.x, clickPoint.y);

  const marker = page.locator('#pinmap .leaflet-marker-icon').last();
  await expect(marker).toBeVisible();

  const areaAtPin = await page.evaluate(async landmark => {
    const e = encodeURIComponent(landmark.easting);
    const n = encodeURIComponent(landmark.northing);
    const response = await fetch(`/api/locations/nearby?easting=${e}&northing=${n}`, {
      headers: { Accept: 'application/json' },
    });
    if (!response.ok) throw new Error(`Nearby HTTP ${response.status}`);
    return response.json();
  }, controlRoom);

  expect(areaAtPin.area?.name || '').toMatch(/control room/i);

  await pinMap.evaluate(el => el._hwrtMapApi.setPlanOpacity(0));
  await page.waitForTimeout(250);
  const imageryMarker = await marker.boundingBox();
  expect(imageryMarker).not.toBeNull();
  await pinMap.screenshot({ path: testInfo.outputPath('map-pin-imagery.png') });

  await pinMap.evaluate(el => el._hwrtMapApi.setPlanOpacity(1));
  await page.waitForTimeout(250);
  const planMarker = await marker.boundingBox();
  expect(planMarker).not.toBeNull();
  await pinMap.screenshot({ path: testInfo.outputPath('map-pin-plan.png') });

  expect(Math.abs(planMarker.x - imageryMarker.x)).toBeLessThanOrEqual(1);
  expect(Math.abs(planMarker.y - imageryMarker.y)).toBeLessThanOrEqual(1);
});
