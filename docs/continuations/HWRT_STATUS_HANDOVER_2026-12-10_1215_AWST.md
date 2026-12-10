# HWRT status and handover

**Snapshot:** 2026-12-10 12:15 AWST (Perth), 04:15 UTC
**Prepared by:** Claude Code session on branch `claude/peaceful-planck-gmixx1`
**Follows:** `HWRT_MAP_SAFETY_NET_2026-12-10_1100_AWST.md` (on PR #15's branch) and `HWRT_MAP_STATUS_2026-11-22_1339_AWST.md` (on `hwrt-v2-install`)

This document covers the whole repository: which branch is which, what is open, what was reviewed and tested today, and what is waiting on a person. Where a fact comes from an earlier handover and was not re-checked here, it says so.

---

## 1. Summary

- **`main` is now HWRT V2.** On 2026-12-10 `main` was moved to `hwrt-v2-install` (`e5cbf5b`, 2026-11-23). The old V1 "CSEM" `main` (`f0c0e8c`) is kept as the tag `v1-final` and the branch `v1/main`. `hwrt-v2-install` still exists and is still what the server deploys from.
- **Two PRs are ready to merge:** [#14](https://github.com/medrescuetech/cselog/pull/14) (map safety net) and [#15](https://github.com/medrescuetech/cselog/pull/15) (map data ownership, stacked on #14). CI is green on both. This session reviewed them and re-ran the tests: no blocking issues found (section 4).
- **Nothing has been deployed** since 2026-11-22. The server was not touched today. Deploying needs server access or Kevin running the steps in section 6.
- **No work was lost** in the interrupted session: every commit is on GitHub.

---

## 2. Branch map

| Branch | Head | Last change | What it is |
|---|---|---|---|
| `main` | `e5cbf5b` | 2026-12-10 (moved) | **HWRT V2**, default branch. Same commit as `hwrt-v2-install`. |
| `hwrt-v2-install` | `e5cbf5b` | 2026-11-23 | HWRT V2 as installed on the server; the server's update script deploys from it. Tags `hwrt-v2-working-2026-11-22`, `hwrt-v2-working-2026-11-23` and `hwrt-v2-before-2026-11-22` mark restore points. |
| `v1/main` (and tag `v1-final`) | `f0c0e8c` | 2026-11-14 | The old V1 "CSEM" `main` (v0.1.0 release prep: Dockerfile, changelog, release checklist, backup and tag scripts), kept for reference. |
| `devin/1796870403-map-safety-net` | `e608399` | 2026-12-10 | PR #14 → `hwrt-v2-install`. |
| `devin/1796874000-map-data-source` | `3ce96c6` | 2026-12-10 | PR #15 → PR #14's branch. |
| `claude/peaceful-planck-gmixx1` | this commit | 2026-12-10 | This session. New `main` plus this document. |
| `v2/release-candidate` | `056b641` | 2026-09-28 | PR #10 → `main`. Older V2 consolidation; superseded by `hwrt-v2-install`. |
| `v2/hwrt`, `gmednet-hwrt-v2-continuation`, `feature/hwrt-reports-locations-20260928` | various | Sept 2026 | Older V2 work branches, now folded into `hwrt-v2-install`. |
| `jules/v2-simulation-testing-…` | | 2026-09-27 | PR #12 → `v2/hwrt`. |
| `jules-2697569721194450969-0c6a3b9c` | `ff4d538` | 2026-10-25 | PR #13 → `main`: status doc only. |
| `fix/remove-unverified-location-tags-…` | | 2026-09-27 | PR #11 → `main`. |
| `copilot/status` | `c859c9a` | 2026-09-25 | Same as an old `main`; no unique work. |

### Open pull requests

| PR | Target | State | Recommendation |
|---|---|---|---|
| [#14](https://github.com/medrescuetech/cselog/pull/14) Map safety net | `hwrt-v2-install` | CI green | **Merge first.** |
| [#15](https://github.com/medrescuetech/cselog/pull/15) Map data ownership, one POI list | #14's branch | CI green | **Merge after #14.** Retarget to `hwrt-v2-install` once #14 is in. |
| [#13](https://github.com/medrescuetech/cselog/pull/13) Status review and roadmap | `main` | Stale (Oct) | Written against V1 `main`; now shows a confusing diff. Close; this document replaces it. |
| [#12](https://github.com/medrescuetech/cselog/pull/12) V2 simulation testing | `v2/hwrt` | Stale (Sept) | Check whether anything is still needed, then close. |
| [#11](https://github.com/medrescuetech/cselog/pull/11) Remove UNVERIFIED badge | `main` | Stale (Sept) | Written against V1 `main`. Check whether V2 already covers it, then close. |
| [#10](https://github.com/medrescuetech/cselog/pull/10) V2 release candidate | `main` | Stale (Sept) | Superseded: `main` is now V2. Close. |

---

## 3. What PRs #14 and #15 change

### PR #14: map safety net

- **One coordinate converter.** `public/js/hwrt-geo.js` is the only place MGA50 metres become Leaflet coordinates (`lat = northing`, `lng = easting`, never negate northing). Older copies that flipped the map north/south are gone, including the unused V1 file `public/js/csem-map.js`.
- **One asset loader.** `resources/views/partials/map-assets.blade.php` loads Leaflet, then `hwrt-geo`, then `hwrt-map`, cache-busted by file time, on every map page.
- **Tests that catch a mirrored map:**
  - `tests/Feature/MapCoordinateGuardTest.php` fails if coordinates are built outside `hwrt-geo.js`.
  - `tests/Unit/SitemapManifestTest.php` checks each raster's manifest against its world file and image size.
  - `tests/Browser/map.spec.js` checks sectors, roads, areas, landmarks and the cursor readout against the raster's own pixel grid, to within 3 px.
- **CI now runs on `hwrt-v2-install`.** Before this it never did, which is how broken tests went unnoticed there.
- **`sitemap/viewer.html`** was still mirrored and is fixed.
- **GA capitalisation migration** rewritten in portable PHP so it runs on SQLite too; same result on MySQL/MariaDB, and servers that already ran it are unaffected.

### PR #15: map data ownership

- **Deploys stop overwriting edited GA sectors and site markers.** After the first import, `sitemap:import` only adds names it hasn't seen. `--reset-overlays` deliberately restores them from the package files. Areas and roads refreshed from ArcGIS import as before.
- **One point-of-interest list:** `Landmark::POI_TYPES` in PHP, passed to the browser as `window.HwrtPoiTypes`.
- **`/map` page script** moved out of Blade into `public/js/hwrt-map-page.js`.
- **Bug fix:** the 15-second map refresh no longer wipes a close note being typed into an open popup.
- **Bug fix:** removed `x-init="init()"`, which made Alpine v3 run every `init()` twice (double board polling, "Map container is already initialized" warnings).
- **Docs:** ownership rules in `docs/04-map-and-georeferencing.md`; UAT scenarios in `docs/13-uat-test-scenarios.md`.

---

## 4. Review findings (this session)

Reviewed the full diff of both PRs against `hwrt-v2-install`.

**No blocking issues.** Checked specifically:

- every map page now loads through the shared partial; no page loads `hwrt-map.js` without `hwrt-geo.js` first;
- every user of `POI_TYPES` was updated to the new keyed format (`MapController` validation and colour, `hwrt-map.js`, `hwrt-map-page.js`);
- no `x-init="init()"` remains in `resources/`;
- the rewritten migration gives the same result as the old MySQL `REGEXP`/`CONCAT` version, in both directions.

**Worth knowing (not regressions):**

1. **Renamed sectors or markers come back on the next import.** `sitemap:import` matches GA sectors by name and markers by (category, name). If an admin renames one in Settings → Map overlays, the next deploy (or map refresh, which also calls `sitemap:import`) adds the original name back as a second copy. The old `updateOrCreate` code did the same, so this is not new. **Fixed in PR #19:** imported rows now carry a stable `import_key` and the importer matches on it. Rows renamed on the server before #19 is deployed still get one duplicate on the first import afterwards.
2. **An open map popup shows stale details.** Because the popup isn't rebuilt while open, its elapsed time doesn't tick until it is closed. This is the intended trade-off for keeping the typed note.
3. **The standalone viewer needs internet access.** `sitemap/viewer.html` loads Leaflet from unpkg.com, unlike the app, which serves Leaflet locally. If the viewer is used on a site network without internet, it will be blank. This is how it always worked. **Fixed afterwards:** the viewer now loads Leaflet from a copy shipped in `sitemap/vendor/leaflet/` first, then the app's `/vendor/leaflet/`, then unpkg.com.

---

## 5. Test results (this session)

Run on PR #15's head (`3ce96c6`, which includes #14), set up the same way as CI (SQLite, runtime sitemap package under `storage/app/hwrt-sitemap/current`, a throwaway bootstrap password).

| Check | Result |
|---|---|
| `php artisan migrate:fresh --seed` | OK |
| `php artisan sitemap:import` | OK: 805 areas, 142 landmarks, 12 sectors, 35 markers |
| PHPUnit (`php artisan test`) | **64/64 passed**, 553 assertions |
| Update-helper safety test (`tests/Support/update-hwrt-script-test.sh`) | **Passed** |
| Playwright: map renders current imagery | Passed |
| Playwright: map features drawn where their MGA50 coordinates say | Passed |
| Playwright: Control Room pin aligned between imagery and plan | Passed |
| Playwright: standalone viewer draws vectors correctly | **Not run to completion here.** This container blocks unpkg.com, so the viewer's Leaflet never loaded. The same test passes on GitHub CI for both PRs. |

GitHub CI on both PRs: `map-browser`, `database-portability (mysql 8.4)` and `database-portability (mariadb 11.4)` all green.

Note: seeding refuses to run unless `HWRT_ADMIN_PASSWORD` is at least 16 characters. That is a deliberate guard, not a fault.

---

## 6. Deploying #14 and #15

From the earlier handover; not re-checked against the server today.

1. Merge #14 into `hwrt-v2-install`, then retarget #15 to `hwrt-v2-install` and merge it.
2. On the server in `~/hwrt-v2`, run `git status --short` and confirm the worktree is clean.
3. Take an extra snapshot first. It contains `.env`, so keep it private and delete it once an off-host copy is verified:
   ```bash
   (umask 077 && tar -czf ~/hwrt-live-$(date +%Y%m%d-%H%M).tar.gz --exclude=vendor --exclude=node_modules -C ~ hwrt-v2)
   ```
4. Run the update with an off-host backup folder:
   ```bash
   HWRT_OFFSITE_BACKUP_DIR=<off-host dir> ./scripts/update-hwrt.sh
   ```
   The script enters maintenance mode, backs up the database dump, `.env`, the runtime map package, uploads and the previous release ref, copies that off-host and checks the copy before touching Git.
5. Hard-refresh `/map` (Ctrl+F5) and check that GA borders, road labels and markers have not moved. Nothing should move: the live app already used the correct conversion, and after #15 the import no longer overwrites GA sectors or markers.
6. Optional: copy the repo's `sitemap/viewer.html` over `storage/app/hwrt-sitemap/current/viewer.html` on the server if the standalone viewer is used; the server copy is still the mirrored version.

---

## 7. Next steps

In rough priority order:

1. **Merge #14, then #15** (section 6, step 1).
2. **Back up and deploy** (section 6). Needs server access (SSH host, user, key) and an off-host backup folder, or Kevin runs the steps.
3. **Keep `main` and `hwrt-v2-install` together.** They are the same commit today. After merging #14 and #15 into `hwrt-v2-install`, bring `main` up to it as well (a fast-forward). Later, consider switching the server's update script to deploy from `main` and retiring `hwrt-v2-install`, so there is only one line.
4. **Close stale PRs** #10–#13 after a quick check (section 2).
5. ~~**Fix renamed-overlay duplicates** (section 4, item 1).~~ Done in PR #19 (merged 2026-12-10).
6. **Finish modularising the map code** (step D, not done in #15): split `public/js/hwrt-map.js` by layer type, and move the inline JS out of `resources/views/settings/landmarks.blade.php` and `resources/views/entries/create.blade.php`.
7. ~~**Serve Leaflet locally in `sitemap/viewer.html`** (section 4, item 3).~~ Done on `claude/peaceful-planck-gmixx1`; with the bundled copy, all 4 Playwright tests pass here, offline included.

---

## 8. Waiting on a person

- [ ] Review and merge PR #14, then #15.
- [ ] Server access, or run section 6 yourself.
- [x] Make `main` the V2 line (done 2026-12-10; V1 kept as `v1-final` / `v1/main`).
- [ ] Decide whether the server should deploy from `main` and `hwrt-v2-install` be retired (section 7, step 3).
- [ ] Decide which stale PRs (#10–#13) to close.
- [ ] Sales brochure (from the earlier handover): give contact details for the "Book a demo" button; decide whether to commit the brochure source (HTML and screenshot script, currently not in the repo). Page 6 claims "automated map-accuracy checks on every change", which is only true once #14 is merged.
- [ ] Decide whether to do the rest of step D (section 7, step 6).
- [ ] Still open from 2026-11-22: confirm the server restore worked; explain "points with no end date"; approve discarding the uncommitted patch in the continuation worktree.

---

## 9. Running the checks locally

```bash
composer install && npm ci && npx playwright install chromium
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
mkdir -p storage/app/hwrt-sitemap/versions/local
cp -a sitemap/. storage/app/hwrt-sitemap/versions/local/
ln -sfn versions/local storage/app/hwrt-sitemap/current
echo "HWRT_SITEMAP_PATH=$PWD/storage/app/hwrt-sitemap/current" >> .env
# set HWRT_ADMIN_PASSWORD in .env to a throwaway value of 16+ characters, and export it for Playwright
php artisan migrate:fresh --seed && php artisan sitemap:import
php artisan test
bash tests/Support/update-hwrt-script-test.sh
php artisan serve --host=127.0.0.1 --port=8000 &
npx playwright test
```

`public/sitemap` is a symlink to the runtime package (`storage/app/hwrt-sitemap/current`), not to the repo's `sitemap/`. After changing `sitemap/viewer.html`, copy it into the runtime package before running the viewer test.
