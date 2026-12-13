# HWRT status and handover

**Snapshot:** 2026-12-13 15:43 AWST (Perth), 07:43 UTC
**Prepared by:** Freebuff session on branch `freebuff/e445512244a3016247c66445`
**Follows:** `HWRT_STATUS_HANDOVER_2026-12-10_1215_AWST.md`

This note covers the review fixes, the new three-tier roles, the test server on the akgmed.org host,
and what is still open. Where a fact was not checked in this session, it says so.

---

## 1. Summary

- **Review findings F-01, F-02 and F-04 are closed.** The code, the review report and
  `docs/HWRT_Testing_Register.csv` agree. F-03 (end-to-end browser testing) is still open.
- **Three roles are live in the code:** `user` (0), `supervisor` (1), `admin` (2). The full test
  suite passes: **104 tests, 776 assertions**.
- **The test site is installed** at `https://test.akgmed.org` on the cPanel host. It serves pages,
  signs in and shows the map imagery. **The map overlays still do not draw.** That is the open item.
- **Nothing is merged to `main` and nothing is deployed to the live site.** The work sits on the
  review branch.

---

## 2. Branch and commit map

| Ref | Head | What it is |
|---|---|---|
| `freebuff/e445512244a3016247c66445` | `7416451` | This session's branch. 12 commits ahead of `main`, 0 behind. Pushed. |
| `main` | `1440036` | Default branch. Merged into the review branch at `590a357`; no conflicts. |

Commits added on 13 December 2026:

| Commit | What it does |
|---|---|
| `063b611` | Adds the supervisor tier and the test-server update script |
| `590a357` | Merge of `origin/main` into the review branch |
| `9c4842d` | `scripts/README.md` script index |
| `7416451` | Guide shows how to find the PHP binary on a host |

Working tree was clean and both sides matched at the last check.

---

## 3. What changed in the code

### Review fixes

- **F-02, MGA50 limits.** `app/Support/Mga50.php` holds the easting and northing rules.
  `CoordinateBoundsTest` covers them.
- **CSV paging tie.** `ReportController` and `EntryController@historyQuery` add `orderByDesc('id')`
  after the timestamp, so two rows with the same second always come back in the same order.
- **F-04, site boundary.** `app/Support/SiteBoundary.php` loads the active `lease` areas and the
  active `boundary` areas, so a point inside either one is on site. `app/Rules/OnSite.php` uses it.
  `Landmark::OFF_SITE_TYPES = ['road_label', 'emergency', 'landmark', 'custom']` lets road labels
  and emergency markers sit outside the boundary.

### Three-tier roles

- `User::ROLES = ['user' => 0, 'supervisor' => 1, 'admin' => 2]`. `atLeast()` already ranked roles,
  so no schema change was needed.
- **User:** board, map, log work, pending, logbook, reports, history, map data, own points of
  interest, location documents.
- **Supervisor:** all user rights, plus all Settings pages except user accounts, and `/error` with
  the error-log download.
- **Admin:** all supervisor rights, plus `/settings/users*` and `/error/clear`.
- `routes/web.php` has one group per tier. The sidebar, the Settings cards and the users page follow
  the same rule. `tests/Feature/UserManagementTest.php` has five new tests for the tiers.

### Test server support

- `scripts/update-test.sh` pulls one branch, saves the test database to
  `storage/app/test-backups/` (last ten copies), runs Composer, migrations, the seeder, the map
  import and the caches, and leaves maintenance mode on failure. Flags: `--branch NAME`,
  `--no-backup`. It stops on a dirty tree, a missing `.env` or a wrong map link.
- `scripts/README.md` is the script index. `docs/14-test-server-cpanel.md` is the full cPanel guide.
  `README.md` and `docs/08-deployment-cpanel.md` point at the guide.

---

## 4. Test server on the akgmed.org host

Facts checked on the host in this session:

| Item | Value |
|---|---|
| cPanel user and home | `akgmxkpo`, `/home/akgmxkpo` |
| Host name | `premium40` |
| App folder | `/home/akgmxkpo/hwrt-test` |
| PHP binary | `/usr/local/bin/php`, version 8.3.37. **There is no `/usr/local/bin/ea-php83` and no `/opt/cpanel/ea-php83/...`** |
| Composer | `/home/akgmxkpo/bin/composer` |
| Database | `akgmxkpo_USER_hwrt_test`, user `akgmxkpo_USER_hwrt_test` (the word USER is part of both names) |
| `HWRT_SITEMAP_PATH` | `/home/akgmxkpo/hwrt-test/storage/app/hwrt-sitemap/current` (set and correct) |
| Map links | `public/sitemap` → `../storage/app/hwrt-sitemap/current`; that link → `versions/seed-initial` |

The first install used the manual steps in `docs/14-test-server-cpanel.md`. `update-test.sh` has
**not** been run on the host yet.

### What broke, and why

1. **Every page returned 500 with an empty body.** `vendor/` was never installed. The guide's
   command used `/usr/local/bin/ea-php83`, which does not exist on this host, so the Composer step
   failed and the next steps failed with it.
2. **Fix:** `php ~/bin/composer install --no-dev --optimize-autoloader`, then
   `php artisan key:generate` (`.env` had no `APP_KEY`), `php artisan migrate --seed --force`,
   `php artisan sitemap:import`, `php artisan optimize`.
3. **The import did not run at first.** The typed line was `php artisan sitemap:importcd ...`, so
   the command name was wrong. After a clean run the tables held 12 sectors, 154 landmarks and
   160 areas.

### Open item: map overlays do not draw

Imagery loads and the layer checkboxes appear, so `/api/layers` works. Areas, roads, landmarks,
sectors and open entries draw nothing, although the tables have rows. The check that separates the
browser from the server:

1. Look for the page warning "Map loaded, but site areas could not be loaded."
2. F12 → Console: `HWRT map: areas unavailable` and similar lines.
3. F12 → Network: status and size of `/api/areas`, `/api/landmarks`, `/api/map-sectors`.
4. Server side: sign in with `curl`, then `curl -s -b /tmp/cj https://test.akgmed.org/api/areas`.
   A `FeatureCollection` means the server has the data and the browser is at fault.

`storage/logs/laravel.log` did not exist, so the app logged no PHP error before this point.

---

## 5. Open items

| Item | Owner | Notes |
|---|---|---|
| Map overlays on the test site | Next session | Section 4 gives the checks. |
| First real run of `update-test.sh` | Next session or Kevin | `PHP_BIN=/usr/local/bin/php COMPOSER_BIN=/home/akgmxkpo/bin/composer ./scripts/update-test.sh` |
| Merge the review branch to `main` and deploy | Needs a decision | Nothing on `main` changed today. The live site is untouched. |
| F-03 end-to-end browser testing | Open in the review report | No browser run was done in this session. |
| Renamed imported polygons | Optional | A rename still leaves a ghost polygon on the next import. A stable import key would fix it. |

---

## 6. Commands used in this session

```bash
# tests, in the work folder (PHP is not on PATH in the VM)
/tmp/php/php artisan test

# on the test host
cd /home/akgmxkpo/hwrt-test
php ~/bin/composer install --no-dev --optimize-autoloader
php artisan config:clear
php artisan key:generate
php artisan migrate --seed --force
php artisan sitemap:import
php artisan optimize

# update the test site from now on
PHP_BIN=/usr/local/bin/php COMPOSER_BIN=/home/akgmxkpo/bin/composer ./scripts/update-test.sh
```
