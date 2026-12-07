# Bulk edit groups at scale: every group field, filters and sort

Status: **the owner decided the open questions on 2026-12-06 (section 6); stage 1 (the catalogue, the
Columns menu with sets, the preference with its migration and privacy, the read-only core columns) is
implemented (2026100516), stage 2 (inline editing of the group's own fields under core's rules, the lock
popover, the save's `field` vocabulary) is implemented (2026100517) except the lock popover inside the
settings modal, stage 3 (the rows web service, the client model with search, filters, sort, paging and
the status line, "Apply to all" over the filtered rows) is implemented (2026100518), and stage 4 (the selection, the
bulk dock and "Set a value…", which replace the Seats card) is implemented (2026100519), and O10 (resizable columns
whose widths are kept per user) is implemented (2026100523); what stays open is the lock popover inside the settings
modal**. A custom field's column key is `cf<id>`, so the stored
preference stays within its 1333 characters; the save's `field` names of section 5 are a separate vocabulary. Mockup:
[`mockups/bulk-edit-columns.html`](mockups/bulk-edit-columns.html). It is live: the filter bar, the Filters
panel, the Columns menu, sorting, the pager, inline editing, selection with the dock and a simulated save all
work on 312 generated groups. The "Scenarios" switches put the page into each state discussed below, and one
switch shows the rejected continuous-scroll variant beside the recommended one.

What the owner asked: the table can show every other group field, with the default columns kept as today; the
user adds columns and edits their data inline. The picture is shown but edited in the existing settings
modal. With hundreds of groups the page needs filters and sorting, and the search is by group name.
`enrol_apply`'s course report is the reference for the filter bar and the column chooser, and the fleet Design
System governs every control (`moodle-dev/docs/design-system/`: `filter-bar.md`, `menu.md`, `chip.md`,
`filter-panel.md`, `data-report.md` for the grid frame, the selection and the dock).

## 1. The page today, and what it does not do

`bulkedit.php` lists the groups selected on `group/index.php`, posted as `groups[]`, through
`distribution::get_destination_groups()`. Its columns are the group (avatar and name), "ID" (`#id` and the ID
number as a read-only badge), "Members" (with the over-capacity badge) and one column per group custom field.
Seats is always shown and the others can be collapsed (preference `local_groupdist_bulkedit_hiddencols`). Only
custom fields are saved inline, through `save_group_fields`: dirty cells only, in chunks of 100, at most 200 a
call. Everything else opens under "Edit" in `group_settings_form`. There is a checkbox filter, "Only groups
without Seats", and a mass action that sets Seats on every row.

At hundreds of groups, and with more fields inline, six things break:

1. **No way to find a group**: no search and no sort. The rows are ordered by `strcmp`, so "Group 10" comes
   before "Group 2".
2. **Every row is in the DOM.** 300 groups × 8 editors is 2,400 inputs, each with a tooltip. Hiding a column
   only hides it (`display: none`), so the inputs are still built.
3. **Mass apply reaches rows nobody can see.** "Apply to all" walks every `tr`, the rows that "Only groups
   without Seats" hides included. With the filter on it overwrites the groups the teacher filtered *out*.
4. **The row action is the last column.** With a wide table "Edit" is off screen, and so is the name of the
   group a cell belongs to once the table scrolls sideways.
5. **Inputs are named by their column alone** (`aria-label="Seats"`). A screen reader hears "Seats" 300 times
   with no group.
6. **"Edit" silently drops the row's unsaved cells.** When the settings modal saves, `updateRow()` deletes every
   dirty cell of that row (`bulkedit.js`, "The modal saved directly"). With one or two inline fields this was
   rare. With every field inline, it loses work.

## 2. Which fields exist, and what each one allows

The `{groups}` columns on 5.3 are `name`, `idnumber`, `description`, `enrolmentkey`, `picture`, `visibility`,
`participation`, `timecreated` and `timemodified`. Group messaging is a conversation and not a column, and
groupings are a separate table. The table below records what core's group form and `groups_update_group()`
impose on each (read on `moodle-503`, `group/group_form.php:180-235`, `group/lib.php:448-520`).

| Field | Inline | Rules the inline save must repeat | Shown as |
|---|---|---|---|
| Group name | yes, text | required, 254 chars, **unique in the course** (`groupnameexists`) | an input in the first column when "Group name" is on in Columns (O2); the labels keep the *saved* name |
| ID number | yes, text | 100 chars, unique in the course (`idnumbertaken`, also thrown by `groups_update_group()`); **read-only without `moodle/course:changeidnumber`** | input; the internal `#id` moves to the row header's tooltip |
| Description | no | HTML editor with files | a one-line plain-text excerpt, its full text in the title; "Edit" opens the modal |
| Enrolment key | yes, password | 50 chars (the column's real width, as the modal already enforces), `groupenrolmentkeypolicy`, unique in the course (`enrolmentkeyalreadyinuse`) | `type="password"`, `autocomplete="new-password"`, as decided for password custom fields; **not sortable** |
| Visibility | yes, select (4 options) | **locked once the group has members**: core's form freezes it and `core_group_update_groups` throws. `groups_update_group()` does *not* check, so the web service must | select; disabled with a lock and "Locked: the group has members" |
| Participation | yes, checkbox | locked with members, as visibility; meaningless (forced off) when visibility is "Only see own membership" or "Hidden" | checkbox; "Not available" when visibility hides it |
| Group messaging | yes, checkbox | only for `can_create_group_conversation()`; off under the two hidden visibilities; **creates a conversation and adds every member** | checkbox (see open question O5) |
| Picture | no | the modal's picture validation (types and `get_imageinfo()`) | avatar in the first column, as today; the optional "Picture" column shows a 40 px thumbnail whose "Change" opens the modal |
| Groupings | no (core's groupings page) | n/a | status labels, read-only; also a filter |
| Members | no | n/a | count with the over-capacity badge, as today |
| Free seats | no (derived) | Seats − members | number, sortable; negative in the danger tone |
| Created, Last modified | no | n/a | dates, sortable |
| Custom fields | as today | as today: provider-backed numbers read-only, whole-number Seats, password text as password | as today |

### Two traps in the write path

- **`groups_update_group()` disables messaging on a partial save.** It reads `$data->enablemessaging` without
  `isset` (`group/lib.php:491-495`). A record carrying only `name` makes it `null`, and `!null && null != 1`
  calls `disable_conversation()`, besides raising an undefined-property warning, which Whoops turns into a
  fatal on 5.x developer sites. The inline save must therefore always pass the group's current messaging state
  unless the user changed it. It must also call the function only with the fields it means to write:
  `update_record()` writes what it is given, and that partial-record behaviour is safe.
- **Uniqueness is checked against the database, one group at a time** (the current save already validates
  "right before saving, so a field with unique values sees the cells this call already wrote"). Swapping two
  names (A→B, B→A) in one save refuses the first rename, because B still exists. The refusal message names the
  other group, and the user saves in two steps (open question O11).

Core fields go through `groups_update_group()`, never `update_record()` directly. That call fires
`group_updated`, invalidates `groupdata`, rebuilds the hidden-groups cache and renames the conversation. The
page makes one call per group, whatever the number of cells. Custom fields keep today's
`instance_form_save()` with absent properties skipped. When a group has both kinds, `groups_update_group()`
saves the custom fields too, so they are passed once, through it.

## 3. Brainstorm

### 3.1 Column chooser

- **A. Today's menu, extended.** Add the core fields to the "Columns" dropdown, unchecked, under the custom
  fields. This is cheap. But the stored preference holds *hidden* columns, so every new column would appear
  for everyone who never opened the menu, which breaks "the default columns stay as today".
- **B. The Design System's choice menu (D113) with sets (D127), as in `enrol_apply`.** Check boxes under two
  headings, "Group" and "Custom fields". "Always shown" marks Group and Seats. Then three sets (Distribution,
  Access, Identity), then "Default columns" and "Reset column widths". The preference becomes the *shown*
  set, and a stored "default" stays the default when new fields appear.
- **C. A per-column heading menu** (hide, sort, fill down) in the spreadsheet style. It is powerful, but it is
  a second control for the same thing, and it is not in the Design System.

### 3.2 Getting hundreds of rows onto the page

- **A. Render everything, as today.** Simple, and the dirty state lives in the DOM. Cost: thousands of inputs
  and tooltips at load and on every re-render, mass actions on hidden rows (problem 3), and a page that scrolls
  for metres.
- **B. Server paging, the data report's model.** A rows web service per page, with sort and filters on the
  server. Unsaved edits on page 1 must survive going to page 2, so they live in a client store anyway. Worse,
  the server filters on *saved* values the client has already changed, which raises the question of what
  "Seats not set" means for a row the teacher just filled. Every page is also a request.
- **C. Client model, client paging.** One web service call loads every group of the scope (values only, about
  20 per group, ~60 KB for 300 groups). Search, filters, sort and paging run in the browser over that model,
  and only the current page (30, 50 or 100 rows) is in the DOM. Edits live in the model, keyed by group and
  field, so they survive paging, filtering and hiding a column.
- **D. Client model, virtual scroll.** As C, with only the rows in view rendered while the table scrolls as one
  list. It has no pager and gives the feel of a spreadsheet. But the table loses rows for a screen reader
  (`aria-rowcount` helps, but browse mode reads only what exists). The browser's own find stops working. A
  focused input is recycled when its row scrolls out. Sticky headers and rows of varying height fight the
  windowing maths, and Behat cannot reach a row that is not in the DOM.

### 3.3 Filters

A Filters panel (`filter-panel.md`) whose facets have counts over the model:

- Seats: Any, Not set, Set (replaces the checkbox)
- Capacity: Any, Over capacity, Full, Has free seats
- Members: Any, Empty, With members
- Visibility: the four core values (several may be chosen)
- Grouping: one choice, "No grouping" included; a searched list beyond eight (D115)
- Picture: Any, With picture, Without picture
- Changes: Any, Unsaved, Not saved (refused). This is the way back to edits on other pages.
- One facet per custom **select** and **checkbox** field. Text and number fields get no facet: the search is
  by name, as asked, and a number range is the "Table view" kind of filter the data report leaves out too.

### 3.4 Sort

- **A. Sortable headings** (`aria-sort`, a button in each `th`), as the data report does. Every column with a
  comparable value is sortable, except description, picture and enrolment key (sorting by a secret leaks its
  order).
- **B. An Organise menu** on the bar (`menu.md`, D49). It has no grouping to offer here, so it would only
  repeat the headings.

The default is Group name ascending, compared **naturally** (`Intl.Collator(..., {numeric: true})`, the
server's `core_collator::SORT_NATURAL`), so "Group 2" comes before "Group 10".

### 3.5 Unsaved edits and what the reader cannot see

- **A column hidden while it holds edits.** (a) Refuse to hide it. (b) Hide it and keep the edits: the menu
  item says "2 unsaved" and the status line says "2 in hidden columns · Show". (c) Discard the edits. Option (b)
  matches how edits already survive paging. Today's rule stays: a refused cell reopens its column.
- **A row that leaves the filter because of an edit.** Filters and sort read the **saved** values, so a row
  holds its place while it is edited and moves only when the user changes the view or saves. After a save,
  the view is re-applied: in "Seats: Not set", the rows just filled leave, which is the point of the filter.
- **Edits on another page.** The status line counts them all. "Show unsaved" applies the Changes: Unsaved
  facet. Save writes all of them. Leaving the page still asks first, as today.

### 3.6 Setting one value on many groups

- **A. Keep the Seats-only "Apply to all" card**, applied to the filtered rows only. This fixes problem 3 but
  stays limited to Seats.
- **B. Selection and the bulk dock (D129-D135).** Each row has a check box in the first column and the page
  has a box in the heading. While rows are selected, the dock offers "Set a value…": a dialog to choose a
  field and a value, committed with "Set for 24". It **stages** the values as unsaved edits: nothing is written
  until Save, as today's hint already promises. Any inline field works, and the selection never reaches a row
  off screen (D131).
- **C. A "fill down" on each column heading.** It is fast, but it is the per-column menu of 3.1 C.

### 3.7 Keyboard and screen readers

- **A. A plain table of inputs, improved.** Each input is named "{column}, {group}" through
  `aria-labelledby`, pointing at the heading and the row header. Enter moves to the same column in the next
  row and Shift+Enter to the previous one, as in a spreadsheet. The arrow keys keep their native meaning,
  because Up and Down step a number input. Escape in a changed cell puts back its saved value, and `/`
  focuses the search. Locked cells are `disabled` with a visible reason linked by `aria-describedby`.
- **B. An ARIA grid** with a roving tabindex, arrows between cells and Enter or F2 to edit. One tab stop for
  the whole table, but a modal editing model that most teachers do not expect, much more code, and screen
  reader modes that differ by browser.

## 4. Critique

- **Paging (C) over the other row strategies.** A renders 2,400+ live inputs and keeps the mass-action
  surprise. B makes filters disagree with what is on screen and costs a request per page. D trades the
  table's accessibility, the browser's find and Behat for a feel nobody asked for. C has one cost: a page
  load reads every group of the scope. That is one query for the groups, one for member counts, one bulk read
  of custom field data, one for grouping links and one for conversations by area. It must not be
  `get_conversation_by_area()` per group: that is an N+1 at 300 groups, the same trap as the handler's
  `returnall: false`. With paging, the DOM never holds more than 100 rows. The cost holds at about 2,000
  groups (one read, ~400 KB). Beyond that, ask for "All groups" scope only with a filter, which no course here
  approaches.
- **The choice menu with sets (B) over extending today's (A).** Storing the shown set is what lets new columns
  arrive switched off. Sets give the three jobs a teacher has on this page (distribution, access, identity)
  one press each. It is the menu `enrol_apply` already ships, and the one the Design System names for a
  table.
- **Headings (A) over Organise (B).** The data report sorts by heading. An Organise menu with only "Sort by"
  would be the same choices in a worse place.
- **Selection and dock (B) over the Seats card (A).** The card was the only bulk tool because Seats was the
  only field the distribution reads. Once every field is editable, a Seats-only tool is the odd one out, and
  the dock is the Design System's place for actions over chosen rows. The dock must sit above core's sticky
  footer (its `bottom` offset is the footer's height, not 12 px), or the two cover each other.
- **The plain table (A) over the ARIA grid (B).** A teacher edits a handful of columns down a filtered list.
  Enter-to-move-down covers that, and the table keeps its native semantics. The grid pattern is the bigger
  build with the worse failure modes.
- **The name edited in the first column (O2, owner's decision).** The critique favoured a separate column: the
  sticky first column says *which group this is*, and editing it there changes the identity under the cursor.
  The owner chose no extra column. The two risks are answered in place instead: the other cells stay labelled
  by the **saved** name (a visually hidden copy in the row header is what their `aria-labelledby` points at),
  and a renamed row shows a "Was: Group 07" line under the input until it is saved or put back with Escape.
- **What only the modal edits:** description (editor with files) and picture (upload and its validation).
  Groupings stay on core's groupings page. The modal itself keeps **every** field (owner, 2026-12-06): a teacher
  who wants one field of one group opens "Edit" instead of adding a column, so there are two ways to edit
  every field, the table and the settings form.

## 5. Proposal

**Layout, top to bottom.** The heading, then the filter bar (`filter-bar.md`):

- The scope as a segmented control, "Selected 24" and "All groups 312" (O1).
- The cluster: the count "312 groups" (`aria-live`), Filters (the funnel with the loud counter) and Columns
  (with its chevron).
- The search capsule: it opens in place, searches by group name, and has the eraser.
- The chips row underneath.

Then a status line: "5 unsaved changes in 3 groups · 2 in hidden columns · Show · Show unsaved" on the left
(`role="status"`), the legend on the right. Then the grid frame. Then the pager ("51-100 of 212", Previous and
Next, the pages, page size 30, 50 or 100, default 50). Then core's sticky footer, unchanged: "Save changes" and
"Back to groups", no cancel.

**Grid.** A `<table>` in the Design System's frame (1 px line, radius 12, the heading sticky, the first column
sticky with a shadow once scrolled). The first column is the row header and holds the select box, the avatar,
the name (an input when "Group name" is on, O2), the row's unsaved mark and the row action "Edit", which is
always reachable (`data-report.md`, row action). Cells are one line with an ellipsis and the full value in
`title`. Resize handles as D124 (O10).

**Unsaved look (O2).** No state is told by colour alone (WCAG 1.4.1):

- An unsaved cell is tinted **whole** in the info tone (`info-tint`, `info-edge`, `info-ink` through the token chain, Boost's
  `#cce6ea` in light), with a 1 px edge in the same tone and a pencil badge in its top-right corner.
- Its editor gains "Unsaved change." in `aria-describedby`.
- The row header carries a pencil beside "Edit" while any cell of the row is unsaved, so a dirty row is found
  even when the changed column is scrolled out of view.
- A refused cell keeps the danger tone, its error line and the icon of core's `is-invalid`; a locked cell keeps
  the lock icon. The legend shows each state with its sign, not just its swatch.

**The lock explains itself.** On a group with members, Visibility and Participation are read-only (core's
form freezes both, section 2), and the lock beside them is an icon button ("Why visibility is locked for
{group}", tooltip "Why is this locked?") that opens a popover (`panel-popover-sheet.md`: popover fixed over the
page, radius lg, `role="dialog"` labelled by its title, the title takes the focus, Escape, the close button, a
press outside or Tab past the end close it and return the focus). For Visibility it holds:

- "Locked for {group}: the group has {n} members", in the warning tone with the lock icon.
- The four modes with core's descriptions (`visibility_help`), the current one marked "Current".
- Why: the members joined under this setting, which decides who can see them; a change would expose or hide
  their membership, so Moodle allows it only while the group is empty.
- How to change it anyway: empty the group on core's Members page, change it, add the members back, or move
  them to a new group.

Participation's popover says what the setting does and why it is locked with visibility. The same lock is in
the settings form. A plain tooltip would not do: the text is long and has a link (`tooltip.md`, "Not for
content the reader must interact with").

**The settings modal** stays the full form, field for field as `group_settings_form` (General, then one section
per custom field category), with core's help icons, and is drawn so in the mockup.

**Columns.**

- Shown by default (today's set): Group, ID number, Members, Seats, then every other custom field.
- Optional: Group name, Description, Picture, Enrolment key, Visibility, Participation, Group messaging,
  Groupings, Free seats, Created, Last modified. "Group name" adds no column: it turns the name in the first
  column into an input (the menu hint reads "Edit in the first column").
- Sets:
  - **Distribution**: Members, Seats, Free seats, Location.
  - **Access**: Visibility, Participation, Enrolment key, Group messaging.
  - **Identity**: Group name, ID number, Description, Picture.
- Always shown: Group, Seats.

**Inline editing.** Text, number, select, checkbox and password, as today, now also for Group name, ID number,
Enrolment key, Visibility, Participation and Group messaging, with the rules of section 2. The enrolment key
is a password input with a show/hide button beside each one (O4): an icon button whose name stays "Show
enrolment key of {group}" while `aria-pressed` carries the state, its tooltip switching between "Show" and
"Hide". It reveals that one cell only and resets on re-render. Password-type custom fields get the same button.
Read-only:
Description (excerpt), Picture (thumbnail and "Change"), Groupings, Members, Free seats, dates, provider-backed
numbers, text areas and other non-inline custom field types.

**Filters, search and sort** as in 3.3 and 3.4 A. The search matches the group name, case- and
accent-insensitively, after `plaintext::format()`.

**Bulk.** Selection and the dock's "Set a value…" (3.6 B) replace the Seats card.

**Save.** As today (dirty cells only, chunks of 100, `MAX_CHANGES` 200), with one change to the web service:
`shortname` becomes `field`, namespaced `core_<name>` or `cf_<shortname>`, so that a custom field whose
shortname is `name` cannot be mistaken for the group's name. Per group, the service validates every cell
(section 2), then makes one `groups_update_group()` call when a core field is among them. Refused cells come
back in `errors`, as today.

**Rows web service.** `local_groupdist_get_bulkedit_rows(courseid, scope, groupids[])`, gated by
`access::may_manage_groups()` and limited to `get_destination_groups()`. It returns values only for the
columns in force, plus what the filters read. The enrolment key travels only while its column is shown, and a
column change re-reads the rows, as in the data report. The returns are an allowlist, so every new key goes
into both the builder and `execute_returns()`.

**New group custom fields.** The catalogue is built from `core_group\customfield\group_handler` on every
page load, so a field the administrator adds appears in the Columns menu at the next load, with no upgrade or
cache purge. The preference also records the fields the user has already seen (the "known" set). A custom
field missing from it is new: it is shown, as every custom field is by default today, and its menu item
carries a "New" hint until the user next changes the columns. An inline type (text, number, select,
checkbox, password) is editable in the table; any other type (date, text area, provider-backed number) is a
read-only column, edited in the modal. A deleted field drops out of the menu and of the stored sets on the
next read, with no error.

**Preference.** `local_groupdist_bulkedit_columns` holds the shown set (or `default`) and the known set. On the first read it
migrates from `hiddencols` (default minus the hidden ones), and `hiddencols` is then deleted. Widths go in a
second preference, or nowhere (O10). Both are declared in `lib.php` and the privacy provider (plugin rule).

**Cluster.** Nothing node-local. The model is built per request from the database, the preferences live in
the database, and nothing is cached. A cold node and a fresh cron see the same page.

**Branches.** AMD and Mustache, not React. The page lives on 4.5 too, and the data report's React shell is
5.3-only. The same build serves 503, 502, 501 and 405, with the Bootstrap 5 polyfill behind the 4.5 body
class (`gap-*`, `form-select`, `visually-hidden`, `fw-*`).

**Stages**, each one a pull request:

1. The catalogue, the Columns menu with sets, the new preference with migration and privacy, and the
   read-only core columns.
2. Inline editing of the core fields, with the save web service's `field` namespace and every rule of
   section 2. This is tier 3: web service, capabilities and writes. `secure-by-design` comes first.
3. The rows web service, the client model, the filter bar, the Filters panel, search, sort and the pager.
4. Selection and the dock's "Set a value…", and removal of the Seats card.

## 6. Decisions (owner, 2026-12-06)

The owner took every recommendation except where the row says otherwise.

| # | Question | Decision |
|---|---|---|
| Modal | Should the settings modal keep every field, or only what the table cannot edit? | **Every field**, as today (owner). Two ways to edit: the table and "Edit". |
| New fields | Does the editor pick up a group custom field added later? | Yes: the catalogue is read on every load and a field the user has not seen arrives shown and marked "New" (section 5). |
| O1 | Offer an "All groups" scope beside the groups selected on the groups page? | Yes, as recommended. Arriving with a selection opens "Selected"; `?scope=all` still asks `may_manage_groups()`. |
| O2 | Edit the name in its own column, or in the first column? | **In the first column** (owner): "Group name" in Columns makes the name editable there, with the saved name kept for the labels and a "Was:" line. The owner also asked for a stronger unsaved look: the whole cell tinted, plus a pencil mark, so the state does not rest on colour (section 5). |
| O3 | Make the default "ID" column an editable "ID number"? | Yes, for holders of `changeidnumber`; read-only for the others. |
| O4 | Enrolment key inline as a password input, or "Set" / "Not set"? | **Inline, with a show/hide button beside each field** (owner). The same button on password-type custom fields. |
| O5 | Group messaging inline? | Yes. The save toast names the conversations created; "Set a value…" confirms above 10 groups. |
| O6 | Replace the Seats "Apply to all" card with the selection and the dock? | Yes. Until then, the card applies to filtered rows only. |
| O7 | Page sizes? | 30, 50 and 100, default 50; no "All". |
| O8 | Groupings as a read-only column and a filter? | Yes; editing stays on core's page. |
| O9 | Search by ID number as well? | No: name only. |
| O10 | Resizable columns, widths kept? | Yes, widths kept per user. |
| O11 | Swapping names or ID numbers in one save? | No: refused with a message naming the other group; save in two steps. |
| O12 | Narrow card layout below 576 px? | Kept, default columns first, optional ones after. |
| O13 | "Edit" on a row with unsaved cells? | Ask first ("Save and open" or "Back") and save that row's cells before the modal opens (problem 6). |
