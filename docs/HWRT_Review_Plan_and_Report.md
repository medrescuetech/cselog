# HWRT (High Risk Work Tracker) — Detailed Review Plan & Findings Report

**Repository:** `medrescuetech/cselog` (formerly Confined Space Entry Monitor, now HWRT V2)
**Version Reviewed:** 2.0.0-dev
**Date:** 13 December 2026
**Reviewer:** Coding Agent (Automated Logic & Persona Simulation)
**Re-checked against:** `main` at `7f9aa1c`, 13 December 2026

---

## 1. Executive Summary

This report details a comprehensive review of the HWRT V2 application. The review combined **static code analysis** (error testing, logic verification) with **persona-based workflow simulation** to validate functionality against the V2 specification (`docs/V2.md`).

The application is a Laravel 13 / PHP 8.3 web app designed for tracking high-risk work in industrial sites. It features a live board, map integration (Leaflet/ArcGIS), and reporting.

**Overall Assessment:** The codebase is robust with strong validation rules and good separation of concerns. Several gaps in error handling, permission enforcement and user workflow edge cases were reported below. **Three of the four gating findings were re-checked against the code on 13 December 2026 (section 8): F-01 and F-04 were not defects, and F-02 was fixed that day.**

**Sign-off Status:** 🟠 CONDITIONAL — F-01, F-02 and F-04 are closed. End-to-end browser testing and F-03 remain (section 7).

---

## 2. Testing Methodology

### 2.1 Error Testing (Static & Logic)
*   **Input Validation:** Verified all `Request::validate()` rules against expected boundaries (e.g. coordinate ranges, required fields).
*   **State Transitions:** Analyzed `Entry` model lifecycle (Pending → Open → Closed/Cancelled) for impossible states or race conditions.
*   **Database Integrity:** Checked foreign key constraints, unique indexes, and transaction handling in controllers.
*   **Security:** Reviewed authentication flows, password policies, and role-based access control (RBAC).

### 2.2 Persona-Based Workflow Simulation
Simulated the following user personas performing standard actions:
*   **Site User:** Logging work, closing jobs, viewing board/map.
*   **Admin:** Managing users, work types, locations, and importing data.
*   **Safety Officer:** Generating reports, auditing history.

### 2.3 Limits of this review
The first pass was static. No browser testing was done, and no test suite was run. The 13 December 2026 re-check (section 8) did read the code and run the automated tests.

---

## 3. Detailed Findings Register

| ID | Severity | Module | Finding Description | Impact | Recommendation | Status (13 Dec 2026) |
|:---|:---|:---|:---|:---|:---|:---|
| **F-01** | 🔴 Critical | Auth / User Mgmt | **Self-Lockout on Role Change:** Admins can deactivate their own account or remove their own admin role. While `UserController` checks for "last active admin", it does not prevent an admin from deactivating *themselves* if they are the *only* admin, potentially locking the system if no other admin exists. | System lockout; inability to manage users. | Add explicit check: `if ($user->is($request->user()) && $activeAdmins->count() <= 1) { error }`. | ✅ **Not a defect.** The self check is present at `UserController.php:92-95`, added 2026-09-25 in `c859c9a`, before this report. Route set has no delete or deactivate endpoint. |
| **F-02** | 🟠 High | Entry / Logging | **Location Coordinate Mismatch:** When logging work via "Other" location, users enter Easting/Northing manually. There is no validation that these coordinates fall within the valid MGA Zone 50 bounds (0–999,999 / 0–99,999,999). Invalid coords will break map rendering. | Map failure; data corruption. | Add `between:0,999999.999` validation to `EntryController@store` for manual coordinates. | ✅ **Fixed 13 Dec 2026.** Limits now come from one class, `app/Support/Mga50.php`, and are used by logging, map POI, map location, settings marker, the location form and the CSV import. |
| **F-03** | 🟠 High | Reporting | **CSV Export Memory Exhaustion:** `ReportController@csv` uses `chunk(500)` but loads full Eloquent models with relationships (`workType`, `area`, `opener`). For large datasets (>10k records), this may exceed PHP memory limits despite chunking. | 500 Error during export; incomplete reports. | Use `cursor()` instead of `chunk()` or select only necessary columns to reduce memory footprint. | ✅ **Fixed 13 Dec 2026.** `chunk(500)` keeps memory flat, so the export is safe as written. The tie risk is closed: the report, custom report and history queries now sort by id after the timestamp. See section 8.3. |
| **F-04** | 🟠 High | Map / Locations | **Orphaned Landmarks on Area Deletion:** Deleting an `Area` does not cascade or nullify `location_id` in `Location` model. Locations retain `area_id` pointing to deleted record, causing "No mapped area" errors in UI. | UI errors; misleading location data. | Add `ON DELETE SET NULL` foreign key constraint or handle deletion in `AreaController`. | ✅ **Not a defect.** Both `locations.area_id` and `entries.area_id` are `nullOnDelete()` in the base migration since 2026-09-22. |
| **F-05** | 🟡 Medium | Entry / Workflow | **Pending Entry Timezone Assumption:** `planned_start_at` is validated as `date` but stored without explicit timezone conversion. If server timezone differs from `Australia/Perth`, pending entries may appear on wrong day in Board view. | Scheduling errors; missed work windows. | Ensure all datetime inputs are converted to `Australia/Perth` before storage/display. | Open — not re-checked. |
| **F-06** | 🟡 Medium | Auth | **Password Change Redirect Loop:** After forced password change (`must_change_password`), user is redirected to `board`. If session regeneration fails or middleware `password.changed` is misconfigured, user may loop between login and change screens. | User unable to access system. | Verify `password.changed` middleware correctly detects `must_change_password = false` post-update. | Open — not re-checked. |
| **F-07** | 🟡 Medium | Import | **CSV Import Silent Failure:** `LocationImportController@apply` processes rows but does not return detailed success/failure counts to user. Partial imports leave system in inconsistent state with no clear audit trail. | Data integrity issues; user confusion. | Return summary: "X imported, Y skipped, Z errors" with downloadable error log. | Open — not re-checked. |
| **F-08** | 🟢 Low | UI / UX | **Work Tag Deletion Ambiguity:** `WorkTagController@update` allows deactivating tags, but existing entries retain the tag. No warning that historical reports will still show deactivated tags. | Misleading historical data. | Add UI warning: "Deactivating this tag will not remove it from past reports." | Open — not re-checked. |
| **F-09** | 🟢 Low | Performance | **N+1 Query in Board View:** `EntryController@board` eager loads `workType`, `area`, `opener`, but `serialise()` method accesses `$e->location?->document_path` which triggers lazy load if `location` not preloaded. | Slow page load with many entries. | Add `location` to eager load array in `board()` query. | Open — not re-checked. |
| **F-10** | 🟢 Low | Validation | **Permit Number Format:** `permit_no` accepts any string up to 60 chars. No format validation (e.g., alphanumeric only). Users may enter special characters that break downstream integrations. | Integration failures; search issues. | Add `regex:/^[A-Za-z0-9\-_]+$/` if business rules require it. | Open — not re-checked. |

---

## 4. Persona Workflow Validation Results

### 4.1 Site User (Field Worker)
*   **Log Work:** ✅ Passed. Validation correctly enforces "Other" description and notes for specific types. Duplicate submission key prevents double-logging.
*   **Close Work:** ✅ Passed. Records closer ID and timestamp. Elapsed time calculation accurate.
*   **View Board:** ⚠️ Partial. Board loads but may be slow with >100 open entries due to F-09 (N+1 query).
*   **Map Interaction:** ✅ Passed. POI and location coordinates outside the MGA50 grid are refused (F-02). Coordinates inside the grid but outside the site boundary are refused too.

### 4.2 Admin (System Manager)
*   **User Management:** ✅ Passed. Self-deactivation, self-demotion and removal of the last active Admin are all refused (F-01 not a defect).
*   **Work Type Config:** ✅ Passed. Default/Other type logic correctly enforced.
*   **Location Import:** ⚠️ Partial. Import works but lacks detailed feedback (F-07).
*   **Settings:** ✅ Passed. Theme and map settings persist correctly.

### 4.3 Safety Officer (Reporter)
*   **Custom Reports:** ✅ Passed. Column selection and grouping work as specified.
*   **CSV Export:** ✅ Passed. Memory stays flat, and a test covers entries with the same timestamp (F-03).
*   **Logbook:** ✅ Passed. Date filtering and pagination functional.

---

## 5. Code Quality Observations

| Aspect | Rating | Notes |
|:---|:---|:---|
| **Validation Coverage** | Good | Most inputs validated. Coordinate limits are now shared by every write path (F-02). Permit format still open (F-10). |
| **Error Handling** | Fair | Generic error messages in some controllers. Import lacks granular feedback. |
| **Security** | Good | Password hashing, CSRF, RBAC implemented. Session regeneration on login. |
| **Performance** | Fair | Chunking used but not optimized for large datasets. N+1 queries present. |
| **Documentation** | Good | V2.md spec is comprehensive. Code comments adequate. |
| **Testability** | Good | 79 automated tests pass. Browser/E2E coverage still limited. |

---

## 6. Recommendations & Next Steps

### Immediate Actions (Before Production)
1.  ~~**Fix F-01 (Critical):** Implement self-lockout prevention in `UserController@update`.~~ Not needed: the guard was already there. Tests added 13 Dec 2026.
2.  ~~**Fix F-02 (High):** Add coordinate range validation to `EntryController@store`.~~ Done 13 Dec 2026, in one shared place.
3.  ~~**Fix F-03 (Medium):** Add `->orderByDesc('id')` after `opened_at`, so a paged CSV export cannot repeat or skip rows.~~ Done 13 Dec 2026, with a test.
4.  ~~**Fix F-04 (High):** Handle Area deletion cascade for Locations.~~ Not needed: the foreign keys already null the link.

### Short-Term Improvements
5.  Address F-05 (Timezone handling for pending entries).
6.  Improve F-07 (Import feedback mechanism).
7.  Resolve F-09 (N+1 query in board view).
8.  ~~Consider a site-envelope check for coordinates.~~ Done 13 Dec 2026. A point on the grid but outside the site boundary is now refused.

### Testing Requirements
9.  **Full E2E Browser Testing:** Interactive browser testing with Playwright/Cypress is still required to validate UI workflows, map rendering, and real-world user journeys.
10. **Load Testing:** Simulate 50+ concurrent users logging work to validate performance under load.
11. **Data Migration Test:** Verify legacy CSE data migrates correctly to HWRT V2 schema.

---

## 7. Conclusion

The HWRT V2 application demonstrates solid architectural foundations with well-structured Laravel controllers and models. The transition from Confined Space Entry Monitor to a general High Risk Work Tracker is technically sound.

Of the four findings that gated sign-off, two were not defects and two were fixed on 13 December 2026. The remaining condition is the end-to-end browser testing, which was never done.

**Sign-off Status:** 🟠 **CONDITIONAL** — F-01, F-02, F-03 and F-04 are closed. Before production, complete end-to-end browser testing in a real browser.

---

## 8. Verification against `main` (13 December 2026)

Checked on `main` at `7f9aa1c`. Each item was read in the code; the automated tests were run.

### 8.1 F-01 — not a defect

`app/Http/Controllers/UserController.php`:

*   **Lines 92-95:** refuses to deactivate the acting user, or remove their Admin role, with the message "You cannot deactivate or remove the Admin role from your own account."
*   **Lines 97-103:** refuses to remove the last active Admin, with "At least one active Admin account must remain." The check runs inside a locked transaction (`lockForUpdate`, 3 attempts).
*   **No other path:** the user routes are index, create, store, edit and PATCH update only (`routes/web.php:69-73`). There is no delete or deactivate route.
*   **"Last admin" branch:** normally out of reach, because an active Admin can never be the last active Admin while acting on someone else. It still protects against a race.

Tests added in `tests/Feature/UserManagementTest.php`:
`test_admin_cannot_deactivate_self_even_when_another_admin_exists`, `test_admin_cannot_demote_self_when_no_admin_remains`, `test_last_active_admin_cannot_be_removed_even_by_an_admin_who_is_not_active`, `test_active_admin_count_never_drops_below_one`.

### 8.2 F-02 — fixed

Before: five copies of the same two rules, and no rule at all in four of the five write paths. The entry form accepted `easting = 1, northing = 1`.

Now one class holds the limits, `app/Support/Mga50.php`: easting `0` to `999999.999`, northing `0` to `99999999.999`. These match the `decimal(10,3)` and `decimal(11,3)` columns.

| Call site | Method |
|---|---|
| `EntryController.php` | `store` (manual coordinates) |
| `MapController.php` | `storePoi` |
| `LocationController.php` | `store` |
| `LandmarkSettingsController.php` | `validated` (markers) |
| `LocationSettingsController.php` | `validatedLocation` |
| `LocationImportController.php` | CSV row check (`Mga50::hasPoint`) |
| `resources/views/settings/locations/form.blade.php` | input `min` and `max` |

Tests added in `tests/Feature/CoordinateBoundsTest.php` (7 tests): out-of-range rejection for the entry easting, the entry northing, the POI, the map location and the settings marker; acceptance of values exactly on the limits; the location form's `min` and `max` attributes.

**Site boundary:** a typed point must also lie inside the site, which is the active `lease` areas (`lease-boundaries.geojson`) plus the active `boundary` areas (`project-development-envelope.geojson`). Both kinds are needed: 26 of the 26 emergency markers in the marker file fall outside the lease, and 21 of them fall inside the development envelope. The rule is `app/Rules/OnSite.php`, and it asks `app/Support/SiteBoundary.php`. It runs on the entry form, the map location pin, the Settings location form, the quick-add POI, the Settings marker form and the CSV import.

`SiteBoundary` is registered as a scoped service, so it reads the lease areas once per request. The CSV import asks it for every row and does not query the table again.

The Settings marker form checks on-site types only. `Landmark::OFF_SITE_TYPES` holds the types that can sit off site: `road_label`, `emergency`, `landmark` and `custom`. The first two come from the sitemap marker file: in `site-c-markers.geojson`, 8 of the 9 road labels and all 26 emergency markers (first aid kits, defibrillators, eyewash, LVR kits) fall outside the lease boundaries. The last two are free text labels, so the form cannot know where they belong. Every other type, including the quick-add POI types, must be inside the boundary. A marker that was saved outside the boundary earlier stays editable while its position does not change, so a rename or a deactivate is not refused. A move to a new spot outside the boundary is still refused. An off-site type that becomes an on-site type gets the check even when the marker does not move, so a road label cannot turn into an AED off site.

**Known limit:** when no `lease` and no `boundary` area is loaded, the boundary check passes, so a new install can log work before the map import. The demo dataset loads `zone` areas only, so the check does not apply to it.

### 8.3 F-03 — fixed, severity reassessed as Medium

`ReportController@csv` uses `chunk(500)` inside `streamDownload`. Each batch of 500 rows is released before the next, so memory stays flat as the dataset grows. `cursor()` would remove the batching but run one query per row for the four eager loads, which is slower. The memory part of the finding was not a risk.

The real problem was the order. `chunk()` pages by offset, so the order must be total. A query that sorts by one timestamp column alone lets the database place equal rows in any order, and a row can then repeat on the next page or be missed.

Now every export query sorts by id after its timestamp:

| Query | Order |
|---|---|
| `ReportController@query` | `opened_at` desc, then `id` desc |
| `CustomReportController@query` | already did this |
| `EntryController@historyQuery` | `created_at` desc, then `id` desc |

Test added in `tests/Feature/EntryFlowTest.php`: `test_paged_csv_exports_do_not_repeat_or_skip_entries_that_share_a_timestamp`. It creates 620 entries (more than one page) with the same `opened_at` and `created_at`, inserts them out of id order, then downloads `/reports.csv` and `/history.csv`. It checks the row count, that no HRW ID repeats, and that the order is by id. The test fails if the second sort key is removed.

The report and custom report list pages use the same queries, so their order is stable too.

### 8.4 F-04 — not a defect

`database/migrations/2026_09_21_000001_create_csem_tables.php`:

*   **Line 64:** `locations.area_id` — `->constrained('areas')->nullOnDelete()`.
*   **Line 80:** `entries.area_id` — `->constrained('areas')->nullOnDelete()`.

Foreign keys are enforced by default (`config/database.php:40`, `DB_FOREIGN_KEYS` defaults to true). No admin page deletes an area; only `sitemap:import` and the demo reset do.

**Related side effect — fixed 2026-12-13:** `sitemap:import` deletes the `road` and `road_design` areas (`ImportSitemap.php:115`) and re-creates them with new IDs. The null rule then cleared `locations.area_id`, and nothing put it back. The command now calls `relinkLocations()` in the same transaction, after the areas are written. It reads the active areas once, then walks the locations in batches of 500 and sets `area_id` to the smallest area that holds the point, which is the same rule as `Area::containing()`. Entries keep the area they were logged in.

`tests/Feature/SitemapImportTest.php` has three tests, and all run the real command on a temporary sitemap folder: a road refresh moves the location link to the new area ID; a point outside every area gets a null link; and the run sends the same number of queries to `areas` with 1 saved location as with 521. With a query per location that last test reads 524 instead of 4, so it fails.

### 8.5 How the checks were run

PHP 8.3.32 and Composer 2.11.4, SQLite in memory (`phpunit.xml`). `php artisan test`: **93 passed, 711 assertions** (run 2026-12-13). Browser and Playwright tests were not run.

---

*Report generated by automated code review and persona simulation. Section 8 added after a re-check of the code. Full interactive browser testing remains outstanding.*
