# HWRT map safety net: handover

**Snapshot:** 2026-12-10 11:00 AWST (Perth)
**Author:** Devin, for Kevin (agillam69)
**Follows:** `HWRT_MAP_STATUS_2026-11-22_1339_AWST.md`

---

## 1. Current state

### Branches and PR (verified at snapshot)

| Item | Value | Notes |
|---|---|---|
| Live line | `hwrt-v2-install` at `e5cbf5b` | No changes pushed to it directly in this session. |
| Work branch | `devin/1796870403-map-safety-net` | Two commits on top of `e5cbf5b`: `5c5629a` (map safety net) and `3c58769` (fix to the update-helper test). |
| PR | [#14](https://github.com/medrescuetech/cselog/pull/14) → `hwrt-v2-install` | Open, not merged. CI green: `map-browser`, `database-portability` (MySQL 8.4 and MariaDB 11.4). Devin Review found no issues. |
| Server | Not touched | This session did no deploys. |

### Why this work was needed

Map changes kept breaking positions, and nothing failed when they did:

- CI never ran on `hwrt-v2-install`: the workflow only triggered on `main`, `v2/**`, `feature/**`, `fix/**` and PRs.
- The "Control Room aligned" browser test compared two rasters that share the same transform. It passed even while every vector and marker was mirrored north/south.
- The MGA50 ↔ Leaflet conversion (`toLL` / `fromLL`) was copied into three places, and the stale copies still negated northing.

---

## 2. What PR #14 changes

| Area | Change |
|---|---|
| Coordinates | `public/js/hwrt-geo.js` is now the only place that converts coordinates (`toLL`, `fromLL`, `extentBounds`, `coordsToLatLng`). The rule: `lat = northing`, `lng = easting`, **never negate northing**, because `L.CRS.Simple` already flips the y-axis. |
| Asset loading | `resources/views/partials/map-assets.blade.php` loads Leaflet, then `hwrt-geo`, then `hwrt-map`, then any extras, all cache-busted by file mtime. It is used by `/map`, `/log`, Settings → Map overlays and the location form. |
| Removed | `public/js/csem-map.js`, a V1 copy that nothing loaded. |
| Guard test | `tests/Feature/MapCoordinateGuardTest.php` fails on `L.latLng(` or `L.latLngBounds(` outside `hwrt-geo.js`, if `hwrt-geo` negates northing, if `sitemap/viewer.html` drifts from it, or if `hwrt-geo` is loaded after `hwrt-map`. |
| Manifest test | `tests/Unit/SitemapManifestTest.php` checks every raster's manifest `extent`, `width_px` and `height_px` against its world file and the real image size (tolerance 0.05 m). It also rejects rotated rasters. |
| Browser test | `tests/Browser/map.spec.js` adds "map features are drawn where their MGA50 coordinates say". The ground truth is the reference raster's own pixel grid, not `HwrtGeo`. It checks sectors, roads, areas, landmarks and the cursor readout to within 3 px, and runs the same check on `sitemap/viewer.html`. With northing re-negated it fails with a 551 px error. |
| CI | `.github/workflows/map-visual-acceptance.yml` now also runs on pushes to `hwrt-v2-install`. |
| Viewer | `sitemap/viewer.html` was still mirrored. It now uses the same conversion as `hwrt-geo` and exposes `window.sitemapViewer` so tests can reach it. |
| Migration | `2026_11_22_000003_capitalise_ga_sector_names` was rewritten in PHP instead of MySQL `REGEXP`/`CONCAT`, so `migrate` works on SQLite and PHPUnit runs. The result is the same, and servers that already ran it are unaffected. |
| Tests fixed | `HwrtV2Test::test_sitemap_import_stores_local_road_features_when_available` now expects the `road` / `road_design` split (named roads vs CAD roads). `tests/Support/update-hwrt-script-test.sh` was broken on `hwrt-v2-install` and never caught because CI didn't run there: its fixture was missing `bootstrap/cache`, and `[[ -f glob ]]` never matches a glob, so that check now uses `compgen -G`. |

Local results: PHPUnit 63/63, Playwright 4/4, update-helper safety tests pass.

---

## 3. How to run the checks locally

```bash
composer install && npm ci && npx playwright install chromium
cp .env.example .env && php artisan key:generate       # DB_CONNECTION=sqlite for local
php artisan migrate:fresh --seed && php artisan sitemap:import
php artisan test                                       # PHPUnit
bash tests/Support/update-hwrt-script-test.sh          # update-helper safety paths
php artisan serve --host=127.0.0.1 --port=8000 &
npx playwright test                                    # browser map tests
```

Gotchas:

- `public/sitemap` points at the **runtime** package `storage/app/hwrt-sitemap/current`, not the repo's `sitemap/`. The standalone-viewer browser test therefore serves the runtime copy of `viewer.html`. Locally, copy `sitemap/viewer.html` into the runtime package after changing it.
- The browser tests rotate the bootstrap admin password on first login. The login helper tries both the rotated and the bootstrap password.

---

## 4. Next steps

### 4.1 Merge and deploy PR #14

1. Review and merge [#14](https://github.com/medrescuetech/cselog/pull/14) into `hwrt-v2-install`.
2. Deploy as usual with `./scripts/update-hwrt.sh` on `hwrt-v2-install`. There are no schema or data changes for servers that already ran `…000003`.
3. Hard-refresh `/map` (Ctrl+F5). Check that GA borders, road labels and markers still line up with the imagery. Nothing should move: the live app already used the correct conversion.
4. Optional: the server's runtime `storage/app/hwrt-sitemap/current/viewer.html` is still the mirrored copy, because the runtime package was seeded only once. Copy the repo `sitemap/viewer.html` over it if the standalone viewer is used.

### 4.2 Remaining steps from the review (not started)

| Step | What | Effort |
|---|---|---|
| C. One source for map data | Hand-edited files (GA areas, named roads, markers) sync from the repo on every deploy, and ArcGIS-refreshed files stay on the server. `sitemap:import` stops overwriting admin-edited GA geometry and colour by name, and geometry stays out of migrations. | 1–2 days |
| D. Modularise | Split `hwrt-map.js` by layer type. Move the inline map logic out of the Blade views (`map/index`, `settings/landmarks`, `entries/create`). Serve `Landmark::POI_TYPES` to the JS instead of duplicating the list. Stop choosing the default raster by the `site-cf` prefix. | 1–2 days |

---

## 5. Sales brochure

- A 6-page A4 sales brochure, `HWRT-Sales-Brochure.pdf`, was delivered in the session chat. It covers the cover, open board, live map, logging, handover/reports and admin.
- The screenshots came from this branch running locally with `php artisan hwrt:demo-seed`. The `[DEMO]` / `DEMO-` prefixes were removed for display, and the demo sectors and zones were hidden.
- The brochure source (HTML and screenshot script) is **not in the repo**.
- The "Book a demo" call-to-action has no contact details yet.
- Page 6 claims "automated map-accuracy checks on every change", which is only true once #14 is merged.

---

## 6. Open items for the user

- [ ] Review and merge PR #14.
- [ ] Give contact details (phone, email, URL) for the brochure call-to-action.
- [ ] Decide whether to commit the brochure source to the repo so it can be regenerated.
- [ ] Approve starting steps C and D.
- [ ] Still open from 2026-11-22: confirm the server restore worked; explain "points with no end date"; approve discarding the uncommitted patch in the continuation worktree.
