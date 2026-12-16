# Guard attendance: analysis, design and how to run it

Replaces the monthly Excel time sheet (`2026 MONTHLY TIMESHEET.xlsx`, one tab per month).

---

## 1. What the Excel sheet does today

| Excel | Meaning | In ISSOBS now |
|---|---|---|
| One block per client (e.g. *LANDS COMMISSION – REGIONAL*), rows per guard | guards posted to that client | guards whose `employees.client_id` is the client |
| `EMPLOYEE NUMBER` (FWSS6600), often blank | employee id | always `FWSS {id}` |
| `SHIFT`: DAY / NIGHT / ROTATE / blank (and one typo, "PAUL") | guard's shift | `client_employee.shift`: day / night / rotate |
| Day cells `1` / `0` / `-` / blank | present / absent / not yet posted / not filled | **P** / **A** / blank / blank |
| Legend: OFF DAY = 1, SICK = 1, PASS = 1 | paid days that are not worked | **OFF**, **S**, **PS** count as paid days |
| `PRESENT = SUM(days)`, `ABSENT = 31 − PRESENT` | totals | Worked, Paid, Absent, Blank |
| `TOTAL SHORTAGES = N` per client | guards needed − guards posted | worked out from the client's **shift plan** |

Problems with the sheet that the new code fixes:

* **Absent was `31 − present`**, so a new recruit's days before joining (`-` or blank) counted as absent, as did
  every blank in a half-filled month. Now only a day marked **A** is absent; unfilled days show as *Blank*.
* **Shortages were typed by hand** and the number of guards a client needs was not recorded anywhere. Now each
  client has a shift plan (day guards, night guards, shift times), and the shortage is worked out per shift:
  3 day guards do not cover a missing night guard. Rotating guards fill whichever shift is short.
* Nothing showed whether a guard was actually at the post. Now guards sign in at the site.

---

## 2. Shift plan per client

* **Client › New contract / Edit**: the old free-text *Guards* box is replaced by *Day guards*, *Night guards* and the
  shift times. Put 0 for a shift the client doesn't need, so *Day only*, *Night only* and *Day & Night* all work.
  `clients.guards` is still kept equal to day + night for the screens that show it.
* **Editing takes effect from a month** (*Plan applies from*). Each change is a new row in `client_shift_plans`, so
  September's shortages stay September's when the client adds a night post in October. The attendance page shows
  the history.
* Saving the edit form without changing the numbers does not create a new plan.

---

## 3. How guards sign in: options considered

| Option | Problem |
|---|---|
| A barcode at the site, scanned with no identity | proves the poster was scanned, not who scanned it |
| A guard login (username + password) | guards share phones and forget passwords; still doesn't prove the guard is at the site; a photo of the barcode works from home |
| **QR poster + FWSS number + PIN + GPS + phone check** (built) | covers who, where and which phone, and needs no account |
| **Supervisor kiosk** (built) | for guards without a smartphone, or with a dead phone |

### 3a. QR poster (guards with a phone)

1. Operations print the **QR poster** for the client (*Attendance › client › QR poster*) and fix it at the post.
   The QR holds a 32-character secret link. **Replace QR code** makes a new one and the old poster stops working at once.
2. Operations **issue each guard a 4-digit PIN**. The PIN belongs to the guard, not to the client's QR code.
   * *Issue PINs & print slips* (top of the grid) gives a PIN to every guard without one (or replaces all) and opens a page of
     cut-out slips (name, FWSS number, PIN).
   * The **PIN** column has *Issue* / *Reset* for one guard; the new PIN appears in a banner at the top of the page.
   * PINs are random (`random_int`), stored hashed, and shown only once. Client pages link here: *Attendance, QR poster & guard PINs*.
3. The guard scans the poster with any phone camera, enters **FWSS number + PIN**, allows location, presses *Sign in*.
   No app and no login. The phone remembers the FWSS number (never the PIN).

Each sign-in is checked:

| Check | If it fails |
|---|---|
| PIN | refused; 5 wrong PINs lock that FWSS number for 15 minutes |
| Guard posted to this client | held for review |
| Time fits the guard's own shift (they may sign in up to 2 h early) | held for review |
| Phone within the site radius (+ the phone's own GPS accuracy, up to 100 m) | held for review |
| Location shared at all | held for review |
| Same phone as the guard's first sign-in | held for review (*Trust this phone* on approval re-registers it) |
| Phone not already used by another guard this shift / not another guard's phone | held for review |

A held sign-in is saved as **?** (pending). It doesn't count until operations **approve** it (then it's present) or
**reject** it (then it's absent) on *Review sign-ins*. The guard is never simply turned away. Late arrivals (more than
60 minutes after the shift starts) are noted but not held.

**Night shifts** belong to the date they start: with an 18:00–06:00 night, a 02:00 sign-in on the 5th counts for the night of the 4th.

### 3b. Supervisor kiosk (guards without a phone)

A supervisor logged in to ISSOBS opens *Supervisor kiosk* on their own phone at the site. It shows the current shift
and the guards posted there. The supervisor taps **P** / **A**, types an FWSS number, or **scans the guard's ID card**
(*Print guard ID cards*: credit-card size, QR `ISSOBS-GUARD:{id}`).

* The supervisor's login shows who marked it, and the supervisor's GPS is checked against the site the same way.
  A *present* marked away from the site, or with no location, is held for review.
* Only the current shift (today or last night) can be marked here; other days go on the monthly sheet.
* If a guard's own scan was held for review, a supervisor confirming them in person at the site clears it.

### 3c. Operations by hand

The monthly sheet (*Attendance › client*) is laid out like the Excel sheet. Click a day to set P / A / OFF / Sick / Pass or
clear it, for the day or night shift. **Excel** exports the month in the old sheet's layout.

*Fill blanks as present* is the old "type 1s then change the 0s" routine, for the guards you tick:

* **Find** guards in the box above the sheet by name, employee number or phone. `kofi mensah` needs both words;
  `kofi, ama, 1042` shows any of them (a list pasted from a message works). *Enter* ticks the first match and clears the box
  for the next name; *Esc* clears it; */* jumps to the box. *Day*, *Night*, *With blanks* and *Ticked* narrow the list.
* **Tick** a guard's box, Shift+click for a run of rows, or the header box for every guard shown. Ticks stay when the search
  changes; the bar says how many ticked guards are not shown.
* **Dates**: from the 1st to today by default (*Yesterday* leaves today open, e.g. before the night shift). Never past
  today, never outside the month.
* The button says how many blank days it will fill. Only blanks are filled: A, Off, Sick, Pass, scans, moves and days the
  guard was not posted here are left alone. Rotating guards and guards with no shift are skipped (the bar names them).

`POST attendance/{client}/fill` takes `month`, `employee_ids[]` (none = every guard posted here), `from`, `to`.

---

## 4. Screens

| Where | What |
|---|---|
| Side menu › **Guard Attendance** | every client you can see (your field; head office sees all), in a server-side table (search by client, branch or field; paging; sorting). **Today**: guards marked out of guards posted, split day / night / rotating; any status counts (present, absent, off, sick, pass), because the point is that the supervisor has dealt with the guard. **This week**: a square per day, Monday to Sunday (green all marked, amber some, red none, blue marked but scans awaiting review, dashed not yet due). Rows with nothing marked sort first and have a red edge; chips filter by *Not marked / Partly marked / Fully marked* and by this month's staffing. *Marking for* checks an earlier day. Month columns (plan, posted by shift, shortage, worked, absent, *uncovered guard-shifts*) stay, some behind *Columns*. See `MarkingWeek` and `AttendanceController@data` |
| Attendance › client | monthly grid, per-day cover against the plan, shift plan + history, site location (*Use my location* while standing at the post), QR poster, kiosk, ID cards, PIN / phone actions per guard |
| Attendance › Review sign-ins | held sign-ins with the reasons and a map link; approve / reject / trust phone |
| `/attend/{token}` | the page the QR opens (public, no login) |

Access follows the client list: Invoice / Finance Manager / Director and HR Manager see every client. Everyone else sees the
active, approved clients of their own field (Tema also sees field 7).

---

## 5. Data

| Table | Purpose |
|---|---|
| `client_shift_plans` | client, `effective_month`, day/night guards, shift times, note, who |
| `attendances` | client, employee, `work_date`, `shift` (day/night), `status` (present/absent/off/sick/pass/pending), `source` (scan/kiosk/manual), check-in time, GPS, distance, device, `flags` (reasons held), who marked / reviewed. Unique per employee + date + shift, so a double shift is two rows |
| `clients` + | `attendance_token`, `latitude`, `longitude`, `attendance_radius_m` (default 200 m) |
| `client_employee` + | `shift` |
| `employees` + | `attendance_pin` (hashed), `attendance_device` |

The guard's posting is `employees.client_id`, the field *Re-assign guard* changes. `client_employee` rows are not removed on
re-assignment, so they are only used for the shift.

---

## 6. Install

```bash
git apply guard-attendance.patch      # or: git am 0001-*.patch
php artisan migrate
php artisan view:clear
```

Then, per client:

1. Set the **shift plan** (edit the client, or on the attendance page).
2. Set each guard's **shift** in the grid.
3. Stand at the post with a phone: **Use my location**, then **Save site**.
4. **Print the QR poster** and put it up. **Issue PINs** to guards. Print **ID cards** for guards without phones.

Notes:

* The app timezone is UTC, which is Ghana time, so shift times need no conversion.
* The QR poster, ID cards and kiosk camera use `qrcodejs 1.0.0` and `html5-qrcode 2.3.8`, served from `public/libs` (see docs/offline-sync.md for offline sign-in).
  The kiosk camera needs HTTPS, which production already has.
* `clients.phone_number1` exists in production but no migration creates it. The new client-form test adds it on SQLite.

Tests: `php artisan test --filter=GuardAttendanceTest` (24 tests).

---

## 7. Absent deduction in payroll

`salaries.absent` is filled from the attendance sheet.

**Absent deduction = days marked Absent in the salary month × daily rate**, never more than the pay it is worked out from.

| Setting (Payroll › Absent deductions, Finance Manager) | Options | Default |
|---|---|---|
| Pay a day is worked out from | Basic salary · Basic + allowances | Basic salary |
| Divided by | Days in the month (28–31) · 30 · 26 | Days in the month: guards work every day, and the old sheet counted all of them |
| Fill automatically when salaries are added | on / off | on |

Example: basic GH₵1,550 in October (31 days) gives GH₵50 a day, so 3 absent days come to GH₵150.

* **When a month's salaries are added** (*Add to Salaries*), each guard with absent days gets `absent` filled in, and the
  success message says how many.
* **Payroll › Absent deductions** lists, for a month, every salary of an employee with attendance that month. It shows the
  absent days, the daily rate, the amount on the salary now, the amount from attendance and the change to net pay. Tick and
  **Apply** to bring salaries in line after late attendance changes (approved or rejected sign-ins, a supervisor fixing the sheet).
  If the salary's totals are already worked out, `total_deductions`, `net_salary` and `cost_to_company` move by the same
  difference. Absent is a plain deduction, so tax and SSNIT are unchanged.
* **What is left alone:**
  * Employees with no attendance in that month: office staff, and guards at clients not yet on attendance keep the amount typed in.
  * Paid (*approved*) salaries.
  * Off, Sick and Pass days (paid), blank days, and sign-ins still awaiting review (**?**, shown as a warning; review them first).
* Every change is logged in `absent_deduction_changes`: days, rate, old and new amount, who, and whether it happened when salaries
  were added or on the Apply page. The page shows the month's history.
* **Salary Excel upload:** a value in the upload's `absent` column still replaces the amount. Leave the column empty to keep
  the attendance amount. (The upload now uses the saved amount in its totals; before, an empty cell counted as 0 in the totals
  while the old amount stayed on the salary.)

Tests: `php artisan test --filter=AbsentDeductionTest` (7 tests).

---

## 8. Overtime and attendance

An overtime entry now writes to the attendance sheet, and overtime and attendance use **one list of shift reasons**
(`App\Support\Attendance\ShiftReasons`).

| Overtime reason | Guard under "Absent / Post Vacant" | O.T guard |
|---|---|---|
| Absent | **A** (absent: counts for the payroll absent deduction) | Present at the entry's client |
| Sick | **S** (paid) | Present |
| Off Duty | **OFF** (paid) | Present |
| Pass | **PS** (paid) | Present |
| Terminated | **T** (not paid, not counted as absent) | Present |
| Shortage, Extra Post, Event/Function, Other | not marked (post vacant) | Present |

* **While the entry is in review** (submitted / branch review) both cells show as awaiting review with the reason, e.g. **S?**,
  and count for nothing: not paid, not absent, not cover. They don't appear in the scan review queue, because they are
  approved on the overtime page.
* **On final approval** (Finance / H.O) the cells become the reason's status and the O.T guard counts as cover, so the
  client's *uncovered shifts* go down.
* **Rejected or deleted** (at any stage), or **edited** (other guard, date, shift or reason): the old cells go back exactly as
  they were before the entry, and a cell the entry created is removed. What was there before is kept in
  `overtime_attendance_links.previous`.
* **Never overwritten:** a guard's own QR / kiosk *present* sign-in for that shift, or a cell owned by another overtime entry.
  The entry shows *not on sheet* in red, with the reason on hover, and attendance is left alone.
* While an entry owns a cell, the attendance grid, kiosk and review queue refuse to change it. The popover says which entry
  it comes from; its link (`/overtime/{id}/open`) opens the daily overtime page on that entry's date and field, scrolled to
  the entry and highlighted.
* **Terminated** is also an attendance status operations can set by hand (grey **T**).
* On the overtime page each row shows what it did: *Absent: sheet pending / on sheet / not on sheet* and *O.T: ...*.
  The reason drop-down is grouped into "Guard named (goes on attendance)" and "Post vacant". Naming an absent guard now
  needs a reason from the list.
* *Off day* is now called *Off Duty* on the attendance sheet, as in overtime.

Tests: `php artisan test --filter=OvertimeAttendanceLinkTest` (8 tests).

---

## 9. Overtime entry form: client first

The quick-entry row on the daily overtime page (and the HR copy of it) is now four steps:

1. **Client / post.** Choose the client (or type a site name if it isn't in the list).
2. **Who didn't show up?** Lists the guards posted to that client, with what the attendance sheet already says for that
   date and shift: guards rostered on this shift first, then rotate / no shift, then the other shift or already present.
   A guard already named on another overtime entry for this shift can't be picked twice. *Nobody (post vacant / shortage)*
   is the first option. Picking a guard sets the reason to Absent, and picking Nobody sets it to Shortage; change either as needed.
3. **Who fills the gap?** Only active guards of this field (and its sub-fields) who are **not already working this shift**:
   present or signed in on the attendance sheet, or covering on another overtime entry. Guards on the other shift are listed first,
   then rotate / no shift, then guards rostered on this shift (worth a check).
4. Officer, amount, phone, **Add overtime**.

Saving also refuses a guard who is already working that shift, or who is both the absent guard and the O.T guard.

On the client's attendance sheet, the covering guard appears as a row labelled **O.T cover** (they're posted elsewhere).
Their present days there count as cover for the client's plan, not as their own posting.

Tests: in `OvertimeAttendanceLinkTest` (now 13 tests).

---

## 10. Guard moved to another client for a shift

A client has 6 guards. A new client, or another client, has nobody at post, so one guard is sent there for the day.

**Rule:** the guard is **present at the client he worked at**, and his own post shows **M (moved)** with a hover saying
where he went. He is never marked absent at his own post, so there is **no absent deduction**.

* **How to record it** (his own client's sheet): click the day, then *Moved to another client for this shift*, choose the
  client, and press **Move**. If an absence was already marked for that shift, it is replaced. **Cancel move** in the same popover undoes it.
* **Other ways it gets recorded:**
  * **Supervisor kiosk** at the other client: a guard from another post can be marked present (relief), but not absent.
  * **QR scan** at the other client is held for review ("posted at ..."). Approving it records the move.
    Rejecting it removes the sign-in; it doesn't make an absence at a client he isn't posted to.
  * **Overtime cover** on his own shift also shows as M at home. Overtime on his *other* shift does not (section 13).
* **On the sheets:**
  * Home: an italic blue **M** cell, with the hover *"Moved to LEXTA AIRPORT: present, day shift"*. A badge on his row
    shows how many M days he has this month. Those days aren't blank, aren't absent, and don't count as cover for home.
  * Other client: he appears as a **Relief** row, and his shift counts as cover there.
  * Excel export: **M**.
* Home can't mark him absent for a shift he worked elsewhere, and *Fill blanks as present* leaves it alone.
* Stored as an ordinary attendance row at the other client with `attendances.moved_from_client_id` = his own post.

### Overtime follows the same rule

When the guard chosen to fill a gap on the overtime form is **on duty this shift at his own post**, covering means
leaving that post. That's a move, not extra work on his own time:

* *Who fills the gap?* lists him last, under **On duty this shift at his own post (will be moved)**. This covers his rostered
  shift, and also when he is already signed in or marked present at his post. Picking him shows a note: his post shows **M**
  and will be one guard short, and moving a guard on duty is usually not extra pay (check the amount).
* Once the entry is saved, his cover cell at the gap is recorded with `moved_from_client_id` = his post. His post shows
  **M** with *"Moved to … (overtime #id)"*: not absent (no deduction), not cover. While the entry is in review it shows as
  awaiting review; on final approval it shows present.
* Whatever his post had for that shift (a fill-blanks P, or even his sign-in) is replaced, and put back exactly as it was if
  the entry is rejected, deleted or changed to another guard.
* On the overtime row the badge reads **O.T (moved)**.
* A guard covering on his **off** shift is unchanged: extra work, not a move.
* "Busy" now means working at **another** client this shift (already moved / relief) or covering another overtime entry.
  Being on duty at his own post no longer hides him; it marks him as a move.

Tests: `php artisan test --filter=MovedGuardTest` (4 tests).

---

## 11. Who can be marked, on which day

Every way of recording attendance (the sheet, Fill, Move, scans, the supervisor's phone,
offline marks) asks one question for the guard and the day: **employed that day, and
posted to this client that day?** Not "today", so a past or mixed month stays right.

* **Employed** (`App\Support\Attendance\Employment`) comes from HR movements, by date:
  *Date of joining*, *Last day employed* (a termination, approved or still waiting),
  *Back at work from* (re-instated). A declined or withdrawn termination counts for nothing.
* **Posted** (`App\Support\Attendance\Postings`) comes from the posting history
  (`guard_postings`) for the days it covers, else the guard's current client.

### After a guard's last day

A **T** on the sheet raises a termination request whose last day employed is the day before
the first T (`AttendanceTerminations`). From the next day on, nothing can be marked for the
guard on any sheet (no P, A, Off, Sick, Pass, no move, no Fill, no scan); only **T** and
**Clear**. Clearing every T withdraws the request and opens marking again. The same holds
for a termination entered on the employee page.

A termination entered **ahead of time** (last day still to come) keeps the guard on the sheet,
and able to sign in, until that day. The posting history ends on the last day employed, not on
the day the termination was typed in.

Marks made after a last day before these checks existed are listed by
`php artisan attendance:after-last-day` (it changes nothing).

### A guard moved to another client mid-month

Re-assigning a guard (Clients / Employees › guards › Re-Assign) asks **Posted there from**
(today by default, back to the start of last month). The posting history then says, for every
day, where the guard was: say Airport 1–14, Bank from the 15th.

* **Airport's sheet** keeps the guard for the 1st–14th (badge "to 14"). The 15th on is greyed:
  "Posted at Bank that day: mark it on that sheet", and cannot be marked there.
* **Bank's sheet** has the guard from the 15th (badge "from 15"). The 1st–14th are greyed.
* **Unmarked** on each sheet counts only the guard's own days there; **Fill** marks only them.
* Days at the other client are not "M": **M** is still only a shift the guard was sent
  elsewhere from their own post (section 10).
* Each record keeps its client, so totals, deductions and cover per client are each
  client's own days. A record already on a day (marked before the move was entered) stays
  where it was, visible on that sheet.

## 12. Off-duty guards as cover; editing, deleting and voiding overtime; shift plan from the sheet

* **Off-duty guards can cover.** In step 3 of the overtime form, guards marked **Off Duty** on the attendance sheet for
  that date and shift come first (*Off duty this shift (free to cover)*). Covering is an extra shift, not a move: his own
  post does not show M.
* **The same guard.** When the guard named in step 2 is only *Off Duty* (not Absent, Sick or Pass), he can also be picked
  in step 3 to work the shift himself.
* **How it shows on the sheet.** An off-duty guard who covers (himself, another post at the same client, or a different
  client; also *Off-day work*) stays **OFF** on his own row, and shows again **at the bottom of the sheet of the client he
  covered**, on a row labelled *O.T cover (off duty)*: `P?` while the entry waits for approval, `P` once approved, when it
  also counts as cover for that shift. That row can only be changed through the overtime entry. Nothing extra is written to
  `attendances` (one row per guard, date and shift): the cover is the entry's link (`overtime_attendance_links.state = offduty`),
  so deleting, rejecting or voiding the entry removes the row and puts the OFF back as it was.
* **Edit or delete until Finance approves.** On the daily page, each entry has *Edit* (loads it into its shift's form,
  *Save changes to #N*) and *Delete*, for whoever entered it, whoever edits or reviews overtime for that office, and
  head office, until Finance / H.O approves it. Editing an entry that was already reviewed sends it back to Branch Review.
  Users who may edit overtime may also delete it (`config/access.php` routes).
* **Void after Finance approves.** Then only Finance / head office (`overtime.approve_ho`) can act on it: **Void**, with
  a reason. A voided entry stays on the daily page struck through (who, when, why); it no longer counts in any total, is
  never paid, and the attendance sheet goes back. An entry already on a pay-out or paid must be taken off the pay-out first.
  Columns: `overtimes.voided_at`, `voided_by`, `void_reason` (the row is also soft deleted).
* **Shift plan from the sheet.** On `attendance/{client}?month=`, setting guards to Day or Night in the Shift column fills
  the shift plan's *Day guards* / *Night guards* with those totals (rotate guards are shown, not counted). A note says the
  plan changed; **Save plan** keeps it, *Put back* restores the saved numbers. *Use these numbers* fills them in at any time.

Tests: `php artisan test --filter=OvertimeEditVoidOffDutyTest`.

---

## 13. A guard on overtime still has his own shift that day

A day guard at Harbour House covers the night at Bank Annex. He was not moved: his day shift at Harbour House still has to
be marked. It used to show **M** there, which hid the blank day from everyone, including *Fill*.

| Overtime is on | His own post shows | Why |
|---|---|---|
| his own shift | **M** | he was taken off his post for it |
| his other shift, own shift marked | **P** (or A, OFF, ...) | the overtime is extra work |
| his other shift, own shift not marked | **-** (amber border), counted as *Blank* | somebody still has to say whether he was there |

Nothing is stored for **-**: it is worked out from the rows (`App\Support\Attendance\OwnShift`), so past months are corrected too.

* **Overtime form, step 3.** When the guard picked has an unmarked own shift that day, the form asks *Was he there?*: Present,
  Off Duty, Absent, Sick, Pass or *Mark later*. The answer is saved with the entry. Not asked when the shift has not started yet,
  or when the user may not take attendance for that client.
* **Daily overtime page.** An entry whose O.T guard still has an unmarked own shift says so on its row, with buttons to mark it.
  This covers older entries, *Mark later* and edited entries.
* **Attendance sheet.** Click **-** and press **P**: it opens on the right shift. *Mark all present* does every **-** on the sheet at
  once (guards with no Day or Night shift are named, not guessed). *Fill* now includes these days.
* **An M that is wrong.** For a move made by hand or on the kiosk: click it, *He was here: mark P*. When it comes from overtime on
  that same shift, the overtime entry has to be corrected instead: he can't be at two posts on one shift. A guard's own QR
  sign-in at the other client is never overridden.
* Deleting or rejecting the overtime leaves his own shift as it was marked.

Tests: `php artisan test --filter=OvertimeOwnShiftTest`.

---

## 14. Next steps (not in this patch)

* **Invoicing**: *uncovered guard-shifts* per client is the quantity for an `ABSENT DEDUCTION` line on the client's invoice.
* **Import** Jan–May from the Excel file if history is wanted in ISSOBS.
