# HWRT user acceptance test scenarios

These scenarios step through every HWRT feature by doing real data entry. Each step gives the exact values to type, so two testers who follow it get the same result.

## Before you start

- **Run these on a test copy, not live.** Scenario 3 edits map overlays and Scenario 15 refreshes the map. On live, both would change the real site map. On live, run only Scenarios 4–13, and use the cleanup at the end.
- All test data starts with `UAT`, so it is easy to find and remove later.
- Never write the `uat.*` passwords in this document or in a shared chat. Generate a fresh password for each account, for example with a password manager. On live, deactivate the accounts as soon as testing ends (see Cleanup).
- Times are relative to when you test. "Now − 40 min" means 40 minutes before the time on your clock, Perth time.
- Coordinates are MGA Zone 50 (EPSG:28350), in metres. Easting is the 6-digit value and northing is the 7-digit value.
- The board turns an entry amber after 2 h open and red after 4 h (`HWRT_AMBER_HOURS` / `HWRT_RED_HOURS`). The board and map refresh every 15 s.

| Tester | Username | Role | Used in |
|---|---|---|---|
| Your normal admin | (existing) | Admin | 1–3, 13–15 |
| UAT Ursula Admin | `uat.admin` | Admin | 13 |
| Luke Logger | `uat.logger` | User | 4–12 |
| Vera Viewer (to be deactivated) | `uat.inactive` | User | 13 |

---

## Scenario 1: Admin setup (users, work types, tags, appearance)

**Settings → Users → Add user** (create three):

| Field | User 1 | User 2 | User 3 |
|---|---|---|---|
| Name | `UAT Ursula Admin` | `UAT Luke Logger` | `UAT Vera Viewer` |
| Username | `uat.admin` | `uat.logger` | `uat.inactive` |
| Email | `uat.admin@example.com` | (blank) | (blank) |
| Role | Admin | User | User |
| Active | Yes | Yes | Yes |
| Password / Confirm | a fresh 16+ character password | a fresh 16+ character password | a fresh 16+ character password |

Negative checks:
- Username `uat logger` (contains a space) is rejected.
- Password `short123` is rejected (minimum 12 characters).
- A Confirm value that differs from the password by one character is rejected.
- Creating `uat.admin` a second time is rejected as a duplicate.

**Settings → Work types → Add**:

| Field | Value |
|---|---|
| Name | `UAT Lifting Operation` |
| Colour | `#0ea5e9` |
| Sort order | `15` |
| Notes prompt | `Crane ID / lift plan no. / exclusion zone` |
| Active | Yes |
| Requires note | Yes |
| Default | No |
| Is "Other" | No |

Then edit the existing **Hot Work** type: change Notes prompt to `Fire watch / extinguisher / gas test`, save, check the change, and change it back to `Fire watch / controls`.

**Settings → Work tags → Add** (three tags): `UAT Night shift`, `UAT Simultaneous ops`, `UAT Gas monitoring`. Then edit `UAT Simultaneous ops`: set it to Inactive, save, then set it back to Active.

**Settings → Appearance:** set Theme to **Light**, check every page, then set it back to **Dark**.

**Expected:**
- All three users appear in the list.
- `UAT Lifting Operation` appears in the Log work dropdown in sort order.
- An inactive tag is not offered on the Log work form.

---

## Scenario 2: Location catalogue

**Settings → Locations → Add location:**

| Field | Value |
|---|---|
| Name | `UAT Sump 4 – north wall` |
| Code | `UAT-SMP-04` |
| Aliases | `sump four, SMP4` |
| Easting | `476410` |
| Northing | `7718930` |
| Reason | `UAT – new sump added to catalogue` |

Then:
1. **Verify:** mark `UAT Sump 4 – north wall` as Verified.
2. **Upload document:** attach any PDF under 25 MB, e.g. `UAT-sump4-isolation.pdf`. Then try a `.docx` and check it is rejected.
3. **Edit:** change Northing to `7718935`. Reason: `UAT – corrected from survey`. Check the pin moves about 5 m north on the edit map.

**Settings → Locations → Import CSV.** Save this as `uat-locations.csv`:

```csv
name,code,easting,northing,epsg,aliases
UAT Pump House 2,UAT-PH-02,476300,7718860,28350,PH2|pump house two
UAT Tank 7 roof,UAT-TK-07,476700,7719050,28350,T7 roof
UAT Duplicate of Sump 4,UAT-SMP-04B,476411,7718934,28350,
UAT Bad row,UAT-BAD,abc,7718900,28350,
```

Upload it and check the preview:
- `UAT Bad row` shows "Expected numeric MGA Zone 50 coordinates and epsg 28350."
- `UAT Duplicate of Sump 4` shows "A saved location is within 15 m; review manually."
- **Apply** is blocked while any row has an error.

Delete those two rows from the CSV, upload it again, and **Apply**. `UAT Pump House 2` and `UAT Tank 7 roof` are created.

**Merge:** use **Add location** to create `UAT Sump 4 duplicate`, code `UAT-SMP-04B`, at 476412 E / 7718937 N, and accept the nearby-location warning. Then merge it into `UAT Sump 4 – north wall` with Reason `UAT – duplicate entry`.

**Archive:** set `UAT Tank 7 roof` to Archived. Reason: `UAT – tank decommissioned`.

**Expected:**
- The merged and archived locations no longer appear in Log work search.
- Searching `sump four` (an alias) finds `UAT Sump 4 – north wall`.

---

## Scenario 3: Map overlays and map settings (test copy only)

**Settings → Map overlays → Add marker** (create three):

| Field | Marker 1 | Marker 2 | Marker 3 |
|---|---|---|---|
| Name | `UAT Muster Point C` | `UAT Haul Road` | `UAT Eyewash – GA3` |
| Category | `uat` | `uat` | `uat` |
| Marker type | Muster point | Road label | Emergency marker |
| Colour | `#22c55e` | `#e2e8f0` | `#dc2626` |
| Easting | `476120` | `476550` | `476480` |
| Northing | `7718900` | `7719100` | `7719000` |
| Active | Yes | Yes | Yes |
| Label visible | Yes | Yes | No |
| Rotation (°) | `0` | `-45` | `0` |
| Notes | `UAT assembly area` | `UAT temporary road` | `UAT plumbed eyewash` |

**Add sector:** draw a rectangle around 476450–476520 E / 7718950–7719010 N, then fill in:

| Field | Value |
|---|---|
| Name | `UAT Laydown A` |
| Colour | `#f59e0b` |
| Fill opacity | `0.25` |
| Notes | `UAT temporary laydown` |
| Active | Yes |
| Sort order | `50` |

**Edit an existing sector:** change GA3's colour to `#ff00ff` and save. Then open **/map** and check GA3 is magenta.

**Map settings:**
- Set Refresh cadence to `manual`, leave Imagery query as it is, set Road colour to `#facc15`, and save.
- On **/map**, pan so GA9 (the Control Room, about 476241 E / 7718808 N) is centred at a comfortable zoom, then click **Save site view**. Reload the page and check it opens at the same view. Then click **Reset site view**.

**Deploy-safety check** (this is what PR #15 fixed): on the server or test copy, run `php artisan sitemap:import`. Check that GA3 is **still magenta** and the UAT markers are still there. Then put GA3 back to its original colour by hand.

**Expected:**
- Markers and labels sit exactly on their coordinates; move the cursor over them and check the readout.
- The road label is rotated.
- The sector is drawn in amber over the imagery.

---

## Scenario 4: Day-shift radio calls (log as `uat.logger`)

Log in as `uat.logger`. Each call below is one **Log work** submission.

| # | Work type | Location | Notes | Permit | Reported by | Tags |
|---|---|---|---|---|---|---|
| 4.1 | Confined Space Entry | search `sump four` → `UAT Sump 4 – north wall` | `UAT 3 entrants, standby Jo, gas test 20.9% O2 / 0 LEL / 0 H2S` | `UAT-CSE-1001` | `Ch.2 – Dave` | `UAT Gas monitoring` |
| 4.2 | Hot Work | `UAT Pump House 2` | `UAT fire watch Sam, extinguisher at door` | `UAT-HW-2001` | `Ch.4 – Priya` | (none) |
| 4.3 | Working at Heights | a Recent location button (any) | `UAT EWP to 12 m, rescue kit on deck` | `UAT-WAH-3001` | `Ch.2 – Dave` | `UAT Simultaneous ops` |
| 4.4 | Electrical Isolation | `UAT Sump 4 – north wall` | `UAT LOTO point MCC-4 breaker 12` | `UAT-ISO-4001` | `Ch.1 – Control` | (none) |
| 4.5 | UAT Lifting Operation | `UAT Pump House 2` | `UAT Crane C-25, lift plan LP-77, 10 m exclusion` | `UAT-LIFT-5001` | `Ch.3 – Mick` | `UAT Simultaneous ops`, `UAT Gas monitoring` |

**Expected:**
- Each entry appears at the top of **/board** with a new HRW reference and a 0-minute age, and is highlighted.
- On **/map**, each pin sits on its location; 4.1 and 4.4 share a point.

---

## Scenario 5: A new spot with no catalogue location (dropped pin)

**Log work:** set Work type to **Excavation**, then click **＋ New location (drop a pin)**. Click the map at about 476520 E / 7718870 N, between ASU Lane and Ammonia Avenue; check the cursor readout.

| Field | Value |
|---|---|
| Location name | `UAT Trench – ASU Lane culvert` |
| Notes | `UAT 1.8 m deep, DBYD ref 12345678, spotter on` |
| Permit | `UAT-EXC-6001` |
| Reported by | `Ch.3 – Mick` |

Submit. At **"Save this location for next time?"** choose **Yes, save**.

Log a second Excavation with a dropped pin at about 476560 E / 7718850 N:

| Field | Value |
|---|---|
| Location name | `UAT Pothole – one off` |
| Notes | `UAT hand dig only` |

At the prompt choose **No, just this once**.

**Expected:**
- The board shows the area each pin landed in, e.g. "Area: GA1" or similar.
- `UAT Trench – ASU Lane culvert` can now be found in location search.
- `UAT Pothole – one off` cannot be found.

---

## Scenario 6: Validation rules (negative data entry)

Each of these must be **rejected** with a message, and nothing should be saved. Some, like 6.3, may be blocked by the form before it is submitted:

| # | Entry | Expected error |
|---|---|---|
| 6.1 | Work type **Other**, location `UAT Pump House 2`, Other description blank | "Describe the high risk work when Other is selected." |
| 6.2 | Work type **UAT Lifting Operation**, notes blank | "UAT Lifting Operation requires notes." |
| 6.3 | No location chosen and no pin dropped | location/coordinates required |
| 6.4 | Late start with time = now + 30 min | "Time cannot be in the future." |
| 6.5 | Schedule with Planned start = now − 1 h | "A planned start must be in the future (Australia/Perth time)." |

Then log one valid **Other** entry:
- Location: `UAT Pump House 2`
- Other description: `UAT pressure testing – hydro test 15 bar`
- Notes: `UAT exclusion barricade, gauge calibrated`
- Permit: `UAT-OTH-7001`

**Double-submit:** fill in a Hot Work entry at `UAT Sump 4 – north wall` with notes `UAT double click test`, then click **Submit** twice quickly. **Expected:** only one entry is created.

---

## Scenario 7: Late logging (job started before the call was logged)

**Log work:** Working at Heights at `UAT Pump House 2`, then tick **Log a late start**.

| Field | Value |
|---|---|
| Logged late — actual start time | now − 40 min |
| Reason | `UAT radio traffic – logged late` |
| Notes | `UAT scaffold inspection, harnesses checked` |
| Permit | `UAT-WAH-3002` |
| Reported by | `Ch.2 – Dave` |

**Expected:**
- On the board the age shows about 40 min, not 0.
- The entry's history (Logbook) records "logged late" with the reason and the actual time it was recorded.

---

## Scenario 8: Scheduled (pending) work

**Log work → tick Schedule in advance** (create three):

| # | Work type | Location | Planned start | Notes | Permit |
|---|---|---|---|---|---|
| 8.1 | Confined Space Entry | `UAT Sump 4 – north wall` | now + 2 h | `UAT night-shift entry, rescue team booked` | `UAT-CSE-1002` |
| 8.2 | Hot Work | `UAT Trench – ASU Lane culvert` | now + 3 h | `UAT pipe welding at culvert` | `UAT-HW-2002` |
| 8.3 | Inspection | `UAT Pump House 2` | tomorrow 07:00 | `UAT weekly pump inspection` | (blank) |

Then on **/pending**:
- **Start** 8.1. It moves to the board as open, with the actual start time = now. The planned time is kept in its history.
- **Cancel** 8.2 with note `UAT welder unavailable – rebooked`. It shows as cancelled and is never on the board.
- Leave 8.3 pending; Scenario 11 uses it.

---

## Scenario 9: Control-room map work (`/map`)

1. Click the pin for 4.2 (Hot Work, Pump House 2). The popup shows the type, location, age, permit and notes.
2. In the popup Close note, type `UAT fire watch 30 min complete, area cold`. Wait **at least 20 s** so one refresh happens; the text must still be there. Then click **Close**.
3. **Add POI:** click **+ Point** (bottom-left tools), then click the map at about 476200 E / 7718950 N. Set Type to **AED** and Name to `UAT AED – temp crib`. A red cross marker appears. Then add one each of:
   - **Hydration station** `UAT Water – crib`
   - **Obstruction** `UAT Road closed – crane`
   - **Gas detector** `UAT Fixed H2S head`
4. Remove `UAT Road closed – crane` and check it disappears.
5. Controls:
   - Drag the plan opacity slider to 0% and then 100%.
   - Switch to the overall plot plan and back to imagery.
   - Change the pin size.
   - Toggle each layer group off and on.
   - Use the draw tools to sketch a line from GA9 to GA1, change the draw colour, then clear it.
6. Check location PDF: open the `UAT Sump 4 – north wall` popup and download the attached PDF.

**Expected:**
- Pins, POIs, GA sectors and road labels stay registered to the imagery at every zoom level.
- Easting increases to the right and northing increases upwards.

---

## Scenario 10: Closing work from the board

On **/board** close each of these, with the close note given:

| Entry | Close note |
|---|---|
| 4.3 Working at Heights | `UAT EWP stowed, area clear` |
| 4.4 Electrical Isolation | `UAT isolation removed, MCC-4 restored` |
| 5 Pothole | (leave blank) |
| 6 Other (hydro test) | `UAT test passed 15 bar 30 min, depressurised` |

Leave 4.1, 4.5, 5 (Trench), 7 and 8.1 open.

**Expected:**
- Closed entries leave the board and the map.
- Entries open longer than 2 h turn amber, and those open longer than 4 h turn red. To test this without waiting, leave the open ones overnight, or log a late start with a time 4.5 h ago.

---

## Scenario 11: Shift handover

**Reports → Handover:**
- From: today, 06:00
- To: now

**Expected:**
- **Still open** lists 4.1, 4.5, Trench, 7 and 8.1.
- **Activity** lists everything opened or closed in the window.
- **Upcoming** lists 8.3 only if it is within the next 12 h.
- Cancelled 8.2 is not listed as open.
- Setting To earlier than From gives "End must be later than start."
- Print or save the report as PDF from the browser.

---

## Scenario 12: Reports, logbook and exports

| Screen | Filters to enter | Expected |
|---|---|---|
| **Logbook** | Search `UAT` | Every UAT entry is listed, each with its event history (created, logged late, scheduled, started, cancelled, closed). |
| **History** | Status = Closed, Work type = Electrical Isolation, From = today | Only 4.4 is listed. Download CSV and check the row. |
| **Reports** | From = today, To = today, Area = GA9 (or the area of `UAT Sump 4`) | The counts match the board. Download CSV. |
| **Custom report** | Date basis = Opened, From = today, Work tag = `UAT Simultaneous ops`, Group by = Work type, Columns = HRW ID, Opened, Closed, Status, Duration (min), Work type, Additional activities / hazards, Permit reference, Reported by, Opened by | 4.3 and 4.5 are listed, grouped under two types. Download CSV and check the columns and order. |
| **Custom report** | Group by = Other type | The hydro test entry appears under its Other description. |
| **Custom report** | Location text = `Pump House`, Status = Cancelled | No rows. Change Status to Pending to show 8.3. |

---

## Scenario 13: Access control and accounts

1. Log in as `uat.logger`.
   - Opening `/settings` must be refused (403).
   - The board, map, log, reports and logbook all work.
2. As your admin, edit `uat.inactive` and set Active to No. Logging in as `uat.inactive` must then fail.
3. Log in as `uat.admin`. Try to set your own Role to User or Active to No; this must be refused ("You cannot deactivate or remove the Admin role from your own account.").
4. As admin, reset `uat.logger`'s password to another fresh password. The old password stops working and the new one works.
5. Check that the **Support** link opens https://support.akgmed.org/ in a new tab.
6. **Error log:** open `/error`, download the log, and check it contains no passwords. Only clear the log on a test copy.

---

## Scenario 14: Mobile and second screen

On a phone or a narrow browser window (about 390 px wide):
- Log one Hot Work entry at `UAT Pump House 2` with notes `UAT mobile entry`, then close it from the board with the note `UAT mobile close`.
- With **/board** open in a second browser window, log an entry in the first window. The second window shows it within 15 s without a reload.

---

## Scenario 15: Map refresh (test copy only)

**Settings → Map → Request refresh.** After the refresh job runs:
- the imagery may update;
- the GA sectors, UAT markers and edited colours from Scenario 3 must be unchanged;
- the map must still be aligned. Hover over the GA9 marker; the readout should be about 476241 E / 7718808 N.

---

## Cleanup

1. Close any UAT entries that are still open, with the note `UAT cleanup`. Cancel any UAT entries that are still pending.
2. Archive the UAT locations and set the UAT work type and tags to inactive.
3. Remove the UAT POIs from the map. Set the UAT markers and the `UAT Laydown A` sector to inactive.
4. Deactivate the `uat.*` users.

Closed and cancelled entries stay in reports and the logbook, because this is an audit log. To leave no trace, run the whole suite on a test copy instead of live.
