# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## Unreleased

### Added

- **Nearest group**, a fifth rule mode, for sites that install the optional address plugins
  (`local_address`, `profilefield_address` and `customfield_address`): each participant goes to the
  group nearest to an address field of their profile. Seats stay the only hard limit, so whoever would
  lose most is placed first and participants are then exchanged between groups while that shortens the
  trips, the long ones first. A tolerance says how far apart groups count as equally near, and the rules
  below decide between those. Whoever lives far from every group is measured from where people of
  another city, or of another state, arrive. The rule asks for the right to read the address field, or
  for `local/address:usedistance`, which measures from cells of about one kilometre. Warnings count the
  participants and groups without a location and the visitors without an arrival point. The distribution
  log keeps the rule and its warnings, and nobody's address. A third group field, *Address*,
  is provisioned where its type is installed. Without those plugins nothing changes. A preview opened
  before the upgrade is refused and asks for a new one. No database changes (2026100539).
- *Why here?* in the distribution log explains a **Nearest group** rule for each participant: *this group is about 6 km
  from the address, number 2 in order of distance. Nearer, but full: South campus (about 3 km).* It says when somebody
  was measured from where people of another city or state arrive, when the nearer group had a place left or counted as
  equally near, and when an address had no known location. For that the log now keeps, in the place of the rule's
  value, whole kilometres to the participant's group and to the nearest one and which groups were nearer: never an
  address, a coordinate or another distance. Kilometres are told only to whoever may read the address field; a role with
  `local/address:usedistance` reads the order of the groups and, in the log, one count of who could not be measured,
  without the reason. They are erased, exported, backed up and restored with the
  participant's other values. A run applied before this version says that it has no distance. No database changes
  (2026100540).
- The rule builder offers *Nearest group* for an address field, and only that mode: two menus of kilometres and, unless
  nobody counts as coming from far, one box for where people of another city arrive and one for another state. A wrong
  number, or a place that cannot be located, is named with its row. Under the rule, *412 of 460 participants located,
  12 of 12 groups* follows the form's filters, with *Locate now* when locations have expired and the site can renew
  them. The preview's rules report shows, by group, how many participants were measured, how many are in their nearest
  group, and their average and longest distance; with fewer than three measured participants no distance is told, to
  anybody. Two web services: `local_groupdist_get_address_coverage` (counts only) and
  `local_groupdist_locate_addresses`, with the event *Expired locations requested*.
- **Suited group**, a fourth rule mode: whoever has an answer goes to groups that have, or do not
  have, what a group custom field says. *How will you get there?: My own car → groups with Parking
  spaces*; *State: not SP → groups with For visitors*; *Needs step-free access → groups with Step-free
  access (must)*. A check box field says yes or no. A number field is a supply: with 40 parking spaces
  the 41st driver counts as not served, and the members a group already has use their share. *Prefer*
  places everybody and warns; *Must* leaves without a group whoever no suited group has a place for,
  and places them before everybody else so that it happens only when there is none. The rule reads a
  profile field, a cohort or a course group, speaks of who has no answer when told to, and matches any
  part of a field that stores several (a state and a city). The preview shows what each group had, who
  should go there and who is not served, and the distribution log explains it for each participant. The
  log keeps the rule's answer while a participant of the run who had it remains, and erases it with the
  last of them, as it does the values its warnings name; an answer nobody in the run had stays. It needs
  no other plugin. No database changes (2026100537).
- The setting *Group features to create* creates the fields such rules ask for: parking spaces,
  motorcycle and bicycle places, a station nearby, a drop-off area, a late start, a place for
  visitors, step-free access, special service places and computers in the room. Any other check box or
  number field of the groups works too.

### Fixed

- In the distribution log, pressing Enter twice on "Show N more" of a group's participants followed the
  link and reloaded the page. The second press now does nothing. No database changes (2026100538).
- When the seats run out, the preview gave two counts of participants without a value, or without a
  grade: the warning and the line beside the rule counted everybody, while the rule's table counted who
  got a group. The warning says they "were allocated", so all of them now count who got a group. The
  distribution log words the same warning, for runs applied from this version on.
- In the preview, a member's name is written whole beside a long rule value. The value's badge took
  the room and left about two letters of the name, with nothing to tell the rest. The badges now go to
  a second line, and a name or a value longer than its column breaks. No database changes
  (2026100536).
- On a phone, the preview's footer keeps its buttons on one line, each with a short label (*Apply*,
  *Shuffle*, *Back*, *Cancel*). They took two lines, which the footer's fixed height cut. Screen
  readers hear the full label at every width. The bulk edit page's two buttons, whose Portuguese
  labels wrapped on the narrowest phones, scroll sideways there instead.
- The keyboard keeps its place after "Shuffle again" and "Show more groups" in the preview, and after
  a page link and "Show more" in the distribution log. The focus fell back to the top of the page. It
  stays on the button pressed or, when that button or link goes away, moves to the first group or
  participant it brought; somebody who has moved elsewhere by then is left there.
- The distribution log says which groups a page holds, "Showing 9 to 16 of 20 groups", and which
  participants when one group is read on its own. It counted the pages before as well, and said
  "Showing 16 of 20 groups" over eight of them.
- **Keep together** no longer sends everybody to a group without a seat limit. Groups that can take
  a cluster whole are now ranked by their final size, as in the fill without rules, so groups with
  and without seats, and groups that start with different numbers of members, fill evenly; only a
  cluster no group can take whole still starts in the group with the most room. A keep-apart or
  balance rule below it no longer splits a cluster that a group can take whole. Plans with a
  keep-together rule can differ from those of the previous version, so the preview's fingerprint now
  carries the allocator's version: a preview opened before the upgrade is refused and asks for a new
  one, and a background run queued or interrupted before it stops as *Aborted*. The participants
  such a run had already placed keep their groups, the others stay without one, and whoever
  applied it gets a message saying how many were placed. No database changes (2026100535).
- A value holding a control character the plugin joins values with (U+001F, which a person can save in
  their own city) counted as another combination of keep-together values, or as the same one as
  somebody else's. Values are now joined without ambiguity and never read back from the joined text.
- With *Ignore users already in the selected groups* off, the preview's rules report, its verdicts and
  the group cards count the participants the groups already have, for every rule, as the placement
  does, and a note says how many. An even result was flagged as uneven, and the reverse. A keep-apart
  rule counts only the repeats this run adds. The distribution log is unchanged.
- The personal data export carries the messages of the conversations of the groups a distribution
  put the person in, and the plugin's privacy text says so. Core exports only those of memberships
  made by hand.
- "Shuffle again" pressed while more groups were loading could draw two plans in one preview and send
  the old plan's fingerprint with the new seed. An answer to an earlier request is now dropped. A
  page of groups that fails to load can be asked for again, and none is skipped.
- The distribution log ignored what was typed while a search was loading, and "Show more" used the
  text being typed instead of the search on screen. The last search typed is now the one answered,
  and a page link pressed after typing opens that search on its first page.
- The rule builder keeps the keyboard's place when a rule is added, moved, removed or changed. The
  suggestions of its search are buttons in a named group, their number is announced, Escape on any of
  them closes the list, and a slower answer to an earlier text no longer replaces the current one.
- On the bulk edit page, a list that fails to load says so and offers "Try again" instead of showing
  "Loading groups..." for good, and switching between selected and all groups goes back when the rows
  do not arrive. The number of selected groups is announced from the first selection on.
- The warning about a split cluster shows a country's, a cohort's, a group's or a checkbox's name
  instead of the stored code. Runs logged before this version keep the text they stored.
- The list of distributions names each rule's mode, which only a colour told.
- The help of *Ignore users already in the selected groups*, *Include future-start enrolments*, the
  overbooking and the seats setting says what each choice does, when to use it and gives an example.
- Erasing a participant's data reads a run's rows only until another holder of each warning value is
  found, and compares a split cluster's values one by one.
- Restoring a course, copying it with its users or recovering it from the recycle bin keeps the
  group memberships a distribution wrote, with or without the course logs. They were dropped
  without a message, and only the memberships added by hand came back. Courses restored before
  this version are not repaired: distribute their participants again. No database changes
  (2026100534).
- On a site that has switched off "Remove HTML tags from all activity names"
  (`formatstringstriptags`), a name holding a `<` glued to the next character is no longer cut short:
  `Grades <5` is shown as `Grades < 5` instead of `Grades `. A rule label recorded in the distribution
  log is no longer decoded a second time there. A test now scans the plugin so that unescaped
  formatting keeps going through `local\plaintext`. Nothing changes with the setting on. No database
  changes (2026100533).

### Added

- **Balance across groups**, a third affinity rule mode beside keep together and keep apart,
  for profile field, cohort and course group sources: each value is spread over the groups in
  proportion (30 holders over 8 groups land 4, 4, 4, 4, 4, 4, 3, 3), where keep apart stops
  having a say once every group holds the value. In the placement order a balance rule weighs how
  many holders of the value a group already has, list position still decides between rules, and
  seats stay the only hard limit. The preview's *Rules report* shows a balance table per rule
  (groups by values, the ideal, an overall row and a verdict), each group card names its value
  furthest from the ideal, and the distribution log explains each placement with the group's count
  and the ideal (2026100507). The idea and the balance table come from
  [local_balancedgroups](https://github.com/kindoflost/moodle-local_balancedgroups) by Kind of
  Lost; no code was taken from it, and the balancing stays local and deterministic.
- The *Affinity* section of the options form has a help text explaining the three modes.
- **Grade items as a balance source**: a rule can read a grade item of the course (a value or
  scale item, a category total or the course total) and balance the groups' average grades
  around the overall average. The engine places the highest grades first and weighs each group's
  graded count and grade sum, so averages stay close while seats stay the only hard limit;
  participants without a grade are placed last and named in a warning. A grade item takes only
  *Balance across groups*, and is offered, accepted and shown only to those holding both
  `moodle/grade:viewall` and `moodle/grade:viewhidden` in the course. The *Rules report* shows
  each group's graded count, average and range with an overall row and a verdict, each group card
  shows its average against the overall one, and the distribution log explains each placement
  with the grade, the group's average and the overall average (2026100508). The grade read is the
  stored final grade: a total awaiting regrade shows its last computed value.

- **Shuffle again** in the preview footer, offered under the random allocation order: it draws
  a new seed and reloads the preview with the same options, so the teacher can look at another
  equally valid plan before applying (2026100506). The idea comes from the *Run again* button of
  [local_balancedgroups](https://github.com/kindoflost/moodle-local_balancedgroups) by Kind of
  Lost; no code was taken from it.
- **Bulk edit: every group field as a column** (stage 1 of `docs/bulk-edit-columns-proposal.md`).
  The *Columns* menu is the Design System's choice menu: the core columns and the custom fields
  under two headings, the sets *Distribution*, *Access* and *Identity*, and *Default columns*. The
  new read-only columns are free seats (in the danger tone below zero), description (a one-line
  excerpt), picture, visibility, participation, group messaging (offered where core offers group
  conversations), groupings, created and modified. The choice is kept per user in the new
  preference `local_groupdist_bulkedit_columns`, and a custom field created later arrives shown
  and marked *New* until the user next changes the columns. The upgrade moves every user's
  `local_groupdist_bulkedit_hiddencols` into it and removes the old preference (2026100516).
- **Bulk edit: the group's own fields in place** (stage 2 of the proposal). The table now edits
  the group name (in the first column, while *Group name* is chosen in *Columns*, with a *Was:*
  line under the editor), the ID number (for holders of `moodle/course:changeidnumber`; read-only
  otherwise, and the internal id moves to the name's tooltip), the enrolment key (a password input
  with a show/hide button, as password custom fields now have too), the membership visibility,
  participation and group messaging (where core lets the user switch it). Each value is checked
  by the rules of core's group form, shared with the settings modal: a unique name and ID number
  (a swap in one save is refused, naming the reason), the enrolment key's length, policy and
  uniqueness, visibility and participation locked once the group has members (a lock button opens
  a popover saying why and how to change it anyway), participation and messaging off while the
  visibility hides the membership. A group whose own fields change is written by one
  `groups_update_group()` call, which keeps its messaging state; turning messaging on creates the
  group conversation with every member, and the save says so. An unsaved cell is tinted with a
  pencil mark, the row gets a pencil too, an editor set back to its saved value is no longer
  unsaved, and *Edit* on a row with unsaved cells saves them first. The enrolment keys reach the
  page only while their column is shown. The save web service names a cell by `field`,
  `core_<name>` or `cf_<shortname>`, instead of `shortname` (2026100517).
- **Bulk edit: search, filters, sort and pages** (stage 3 of the proposal). The page is a shell,
  and its rows come from the new read-only web service `local_groupdist_get_bulkedit_rows`
  (`moodle/course:managegroups`; the selected groups, or every group the user may see), into a
  model in the browser. The filter bar switches between *Selected* and *All groups* (also opened
  with `?scope=all`, with no selection), counts the groups shown, searches them by name (case and
  accents ignored), and opens a *Filters* panel: seats, capacity, members, visibility, grouping,
  picture, unsaved or refused changes, and each custom select and check box field, every option
  with its count. Active filters show as removable chips. The headings sort (natural order,
  "Group 2" before "Group 10", as the page now opens), and the table is paged 30, 50 or 100 at a
  time. Unsaved edits survive paging, filtering, sorting and hidden columns, and a status line
  counts them, says how many sit in hidden columns and shows them. Filters and sort read saved
  values, so an edited row keeps its place until the save. Showing the enrolment key column no
  longer reloads the page (2026100518).
- **Bulk edit: selection and *Set a value…*** (stage 4 of the proposal). Each row has a check box
  in the first column and the first heading selects the whole page; selected rows are tinted. The
  selection belongs to the page on screen: changing the page, the page size, the sort, the
  filters, the search or the scope empties it. While rows are selected, a dock under the table,
  above the sticky footer, counts them and offers *Clear selection* and *Set a value…*: a dialog
  to choose any field the table edits in place (by its column name) and a value, drawn with the
  cell's own editor, committed with *Set for {n}*. It stages the value as unsaved changes on the
  selected groups, exactly as typing it in each cell would, and nothing is stored until *Save
  changes*. Groups whose cell cannot be edited are skipped, and the dialog says how many and why
  (visibility or participation locked by members, a setting the visibility turns off). Turning
  group messaging on for more than ten groups asks first. The dock replaces the *Apply to all*
  card of the seats field (2026100519).

- Bulk edit: **resizable columns, kept per user**. Each heading but the row's *Edit* ends in
  a handle: drag it, or focus it and press Left or Right (16 pixels a press) or Home (the default);
  a double click restores the default too. A column is never narrower than 80 pixels (104 for a
  date, 200 for the first column, which carries the row box) nor wider than 800, and a narrow
  cell clips its text with an ellipsis. The widths are stored in a second user preference,
  `local_groupdist_bulkedit_widths`, read against the columns that exist on every load and
  exported by the privacy provider; *Reset column widths* in the *Columns* menu puts every column
  back. Without JavaScript, and in the narrow card layout, the table keeps its automatic layout.
  Uninstalling the plugin now removes its user preferences (2026100523).

### Changed

- The bar above the bulk edit table is the family's filter bar, a copy of `local_dimensionskit` written by `mdl kit
  sync`, in place of the plugin's own. A filter applies as it is pressed, with its count beside it, and *Show N* only
  closes the panel, which is a sheet on a phone. Every filter in force and the search show as chips, and *Clear all*
  releases them together. Groupings are searched in a list when there are more than eight. In the *Columns* menu the
  sets come before the columns. The table still opens, filters, sorts and saves as before, and is there even if the
  bar cannot be loaded. No database changes (2026100541).
- Bulk edit: the bar above the table follows the fleet Design System. The scope is a segmented
  control (*Selected* and *All groups*, each with its count, drawn only while groups are selected)
  whose chosen cell sits on a sliding thumb; the result count reads *{n} groups*; *Filters* and
  *Columns* are icon buttons in one capsule, *Filters* with a badge counting the filters in force;
  the search is a button that opens its field in place, with an eraser (*Clear text*), `/` to open
  it and Escape to fold it, and a text in force shows as a chip while the field is folded.
  The *Filters* panel is a popover 22rem wide under the bar's end, its options toggle chips with
  their counts, *Groupings* (and any facet with more than eight choices) a search above a list of
  check rows, with *Clear filters* and *Show N* in its footer. The status line holds the unsaved
  changes, or *No unsaved changes*, at its start and the legend at its end, whose swatches are now
  painted (they were transparent on Moodle 5.x) (2026100524).
- Bulk edit: the group settings window shows the table's lock button beside a frozen visibility
  and participation; it opens the same popover, which says why the setting is locked and how to
  change it, and Escape closes the popover before the window.
- Bulk edit: toggles change state with a short transition, and the *Columns* menu, the *Filters*
  panel, the lock popover, the *Set a value…* dialog and the search field open with a short fade
  and move, unless the reader's system asks for reduced motion.
- Bulk edit: the *Only groups without seats* check box is replaced by the *Seats* facet of the
  *Filters* panel (*Not set*).
- The rule builder no longer offers text area and date custom profile fields as sources: their
  values do not group people (a date is a timestamp almost everyone holds alone). Runs already
  recorded with one keep their values in the distribution log. A checkbox field's values now read
  *Yes* and *No* in the preview and in the log of new runs, instead of `1` and `0`. Choosing which
  field types suit a grouping follows local_balancedgroups (Kind of Lost), which offers menu,
  checkbox and text fields; no code was taken from it.

- The audit's "Clear filters" and "Show more members" links and the rule builder's clear-source
  cross no longer show an underline, at rest or hovered; the pointer changes their colour instead
  (2026100505). Links inside running text keep their underline.
- Release zips and GitHub downloads now carry `lang/pt_br`, with every other language in the
  repository: many sites install straight from GitHub. The package for the Moodle plugins
  directory stays English-only and is built apart.

### Fixed

- Labels that carried a number or a field name into a lang string (the rule row labels, the preview
  cards and rules report, the audit "show more" link, the bulk edit legend, the preview notice and
  the selected groups heading) are now built by the exporter or the module and printed escaped once,
  instead of being handed to the string helper as a variable (D200, K41). No visible change; a new
  test fails when a template does it again (2026100532).
- The distribution log names a participant or an applier who can no longer be identified
  "Deleted or anonymised user" instead of "Removed participant", which read as somebody who had
  only left the course. A deleted account and a privacy erasure are stored alike (the account's
  deletion pseudonymises the log), so one label covers both (2026100531).
- Bulk edit: the Columns button draws a columns icon (Font Awesome's table-columns, mapped by
  the plugin) instead of the table icon, which reads as a table/cards view switch (2026100528).
- Bulk edit: the Columns menu is as wide as its widest item (up to 24rem) instead of its
  16rem minimum, so a hint such as "Edit in the first column" no longer squeezes its column's
  name onto three lines (2026100527).
- Bulk edit: a course without groupings has no *Groupings* filter (its "No grouping" held every
  group, and its search read "Search 0 groupings"). In the group settings dialog the
  participation lock sits beside the help button instead of inside the checkbox's label, so
  a screen reader no longer reads the lock's name as part of the setting (2026100526).
- Bulk edit: the Filters panel and the Columns menu fit the room between their button and the
  bottom of the window (on open, resize and scroll) instead of running past it; the panel's
  options scroll and its footer stays in view. The facet search reads "Search 12 groupings" and
  `Search "Field"`, in sentence case. The `/` shortcut now opens the search on a Moodle page (it
  waited for any menu of the page, and core's navbar menus always counted). In the group settings
  dialog the lock sits beside the frozen value in the same row, and "Set a value..." has its close
  button at the end of its header (2026100525).
- Bulk edit: the table scrolls in a frame of its own, at most 34rem tall, with the heading row
  held at the top and the first column (the row box and the group) held at the start, so the
  group name stays in sight while scrolling across many columns. A cell reached by Tab or a
  click scrolls out from under the held heading and column (WCAG 2.4.11) (2026100522).

- Bulk edit: the *Set a value…* dialog has the look of core's modal dialogs on 5.x. Its wrapper
  lacked the `modal` class, under which Bootstrap 5 declares the dialog's background, border and
  padding, so the dialog was drawn bare over the table (2026100521).

- Bulk edit: a row brought into view by Tab or a click no longer lands under the selection
  dock. While the dock shows, its strip and core's sticky footer's are kept out of scrolling's
  reach (WCAG 2.4.11) (2026100520).

- The bulk edit table shows the stored option of every select-type group custom field (a
  "Shift" select, for example). Each cell's options lost their selected flag when the row was
  built, so every select cell read blank even when the value was saved.
- A grade item rule now brings the group averages together when the groups end with different
  numbers of graded members. The placement balanced grade sums, which equals balancing averages
  only at equal counts: twelve participants, one without a grade, over three groups ended with
  averages 67.00, 65.75 and 75.00 against 68.73. After placement, participants who differ only in
  that grade are exchanged between groups while that brings the averages closer (68.25, 68.75 and
  69.33 there); an exchange never changes a group's size, another rule's outcome, a keep-together
  pair or a participant kept in their group, and the preview and the apply take the same
  exchanges (2026100509).
- A count of one participant without a grade, or without a value in a rule's field, reads in the
  singular ("1 participant has no grade…", "1 participant without a value") in the preview's
  warning and rules report and in the distribution log, instead of "1 participants" (2026100509).
  The keep-apart warning does the same for one placement, "1 placement repeats the value inside a
  group" (2026100514).
- A group named twice in a run's snapshot (an edited backup) is one section of the distribution
  log, with its participants counted once, for a reader who sees every group (2026100515).
- A distribution over a course with tens of thousands of candidates no longer fails on
  PostgreSQL's limit of 65535 placeholders: the per-participant lookups behind profile field,
  cohort, group and grade rules and the future-enrolment marker run in chunks of 1000 ids, with
  the same result (2026100511).
- A posted overbooking above 99 is held to 99 by the preview web service and the apply, the range
  the options form accepts; and the group settings modal refuses a negative seat count, as the
  inline save does, even where the seats field's minimum was cleared (2026100511).
- The *Seats* and *Location* fields and their category, re-created when an administrator deleted
  them, are named in the site's default language, never in the language of the teacher whose
  request re-created them (2026100511).

### Security

- **Audit round 4, F-12**: a populated group's visibility and participation could be changed
  through the group settings dialog, because a frozen element still posts what it is sent. The
  dialog's validation and its save now ask the same rule as the inline save
  (`group_rules::membership_settings_errors()`), the save asks it again against the members of
  that moment, and the frozen elements show the stored values after a refused change.
- **F-13**: a visibility outside core's four (999) skipped core's
  guard that turns participation and messaging off under a visibility hiding the membership.
  Both doors now refuse an unknown visibility, participation or messaging value with
  "Choose one of the options offered."; under a visibility hiding the membership the dialog writes
  participation and messaging off, as core does (2026100529).
- **F-14**: the bulk edit description excerpt is cut as plain text: `shorten_text()` read a
  description such as "<xxx ...>" as a tag and kept it whole past the 80 and 500 character caps.
- The web service description of `local_groupdist_save_group_fields` names the group fields it
  saves besides the custom fields.
- **Informative note 1**: a password-type text custom field's stored value reached the bulk edit
  page, the rows web service and the settings dialog's refreshed row whatever columns the user
  showed. It now travels only while the user's stored choice shows its column, as the enrolment
  key does: such a field is no default column and does not arrive shown when it is new, a hidden
  one's cell holds no value and no editor, and showing the column stores the choice, then reads
  the rows again (2026100530).
- The group settings modal of the bulk edit table edits only the groups the bulk edit page lists
  to the caller, like every other door to them: a group the caller may not see (a hidden group
  without `moodle/course:viewhiddengroups`) is refused. A missing group id and a group in a course
  the caller may not enter now read alike, so the modal no longer tells which ids exist
  (2026100511).
- A password-type custom profile field is no longer offered as a rule source, and the options
  form, the preview web service and the apply refuse it in a new rule; the log masks the rule of a
  run recorded with one (see below). In the bulk edit table, a password-type group custom text field is
  drawn as a password input (2026100511).
- The background apply asks again, when it runs, whether the teacher who queued it may still
  apply the distribution: the course must exist, the teacher must still hold
  `local/groupdist:distribute` and an active way into the course (a suspended or ended
  enrolment keeps the role, so the capability alone does not tell), and every rule's source, the role and the cohort must still be
  available to them. Otherwise the run is aborted and the teacher is told, without a retry
  (2026100511).
- Two applies of one course can no longer decide on the same state: `apply.php` holds a course
  lock from its pending-task and used-seed checks through the write or the queueing of the
  background task, and the task holds it around its recompute and write. A second apply that
  cannot get it within five seconds goes to the status page; a task that cannot get it is run
  again a minute later, which core does not count as a failure (2026100511).
- The member filter's role menu offers only the roles core's own auto-create groups page offers
  (the course's profile roles the user may see), and the preview web service, the options form and
  the apply refuse any other role (2026100511).
- The group settings modal's title, its "group name already exists" error and its "invalid file
  type" error escape the group name and the uploaded file name, and the bulk edit table keeps only
  column keys it knows from the stored hidden-columns preference (2026100511).
- In a course in separate groups the distribution log is read only by holders of
  `moodle/site:accessallgroups`, and only by someone who enters the course as staff (a
  teacher whose enrolment is suspended or ended is refused, even where guest access lets them
  in); the run list, the run detail, both web services, the course *Reports* link and the
  button on the progress page ask the same rule (2026100512).
- The distribution log leaves out the destination groups the reader may not see (hidden
  groups, and a members-only group to a non-member), with their participants, in the sections,
  the searches, the counts, the run totals of the run page and the run list, and the "Why
  here?" lines. Run-wide warning counts other than seats are not recounted. A run records each group's visibility at
  apply time; runs recorded before read the group's current visibility (2026100512).
- A masked group or cohort rule reads "A group hidden from you" or "A cohort hidden from you"
  instead of the recorded name, and its warnings no longer count participants or name values
  (2026100512).
- A rule on a password text profile field is masked for every reader, administrators included:
  runs recorded before such fields were refused as sources, or before a field became a
  password, keep the plaintext values (2026100512).
- A run id of another course and a run id that does not exist get the same answer from the page
  and the web services (2026100512).
- A deleted account reads as a removed participant (no name, no profile link) in the run list,
  the run detail and the "Why here?" peers, and is not found by the participant search
  (2026100512).
- A restored run points its group rules at the restored groups; a group left behind gets a
  negative stand-in id, never the source course's id. Grade item rules are masked after a
  restore, and profile field and cohort rules too when the backup comes from another site.
  Stored warnings are read through an allowlist of types with numeric fields cast, and recorded
  labels and warning values are formatted when read. Runs restored before this version keep
  their rules as they were (2026100512).
- The privacy metadata declares the run's warnings, which can name a rule value shared by
  several participants (2026100512).
- Every door of the plugin asks the same rule as the background apply: the distribution page,
  the progress page, the apply, the preview and both search web services ask
  `local/groupdist:distribute`, an active way into the course as staff and, in a course in separate
  groups, `moodle/site:accessallgroups`; the bulk edit page, its save web service and the group
  settings modal ask `moodle/course:managegroups` and an active way in. A teacher whose enrolment
  is suspended or ended is refused at every one of them, even where guest access lets them into
  the course, the site course is refused to everyone, and the course page shows each button only
  to those its page lets in (2026100513).
- The distribution log hides a destination group by the more restrictive of the visibility
  recorded at apply time and the group's current one, so a group hidden since the run is hidden;
  a recorded value outside core's four reads as hidden. A restore stores such a value as hidden,
  and brings the log only together with the participants (2026100513).
- For a reader from whom a destination group is hidden, the run totals count the planned
  memberships, as the stored totals do, and the participants the run kept where they were
  (already in a selected group, perhaps the hidden one) are left out of the log (2026100513).
- When the last participant who held a value named in a run's warning is deleted or has their
  data removed, the warning keeps its count and says in a sentence of its own that the value has
  been removed; the upgrade does the same for participants deleted before, and a restore for the
  participants a backup did not carry (2026100513, wording 2026100514).
- An account deleted before its run rows were pseudonymised no longer counts as holding a
  warning's value, a run whose warnings do not change is not written again when a participant is
  removed, and a group named twice in a run's snapshot keeps its more restrictive visibility
  (2026100514).

## v5.3-r3 (2026100503) - 2026-10-29

### Added

- `\local_groupdist\seats::for_groups()`, a public reader of each group's
  declared seats and current member count for other plugins. It is the only
  class outside `classes/local/`, which stays internal.

### Fixed

- The plugins directory readiness test splits a stylesheet rule's selector list
  at top-level commas only: a comma inside `:not()`, `:is()`, `:where()` or
  `:has()` no longer cuts a selector into fragments that read as unscoped.
- The README's requirements line called the 5.3 branch alpha; it reads like
  the other branches now.

## v5.3-r2 (2026100502) - 2026-10-23

### Fixed

- Privacy: the group memberships a distribution writes (stamped with the
  component `local_groupdist`) are now exported on a data request and removed
  on a deletion request. Core's group provider handles only memberships with no
  component, so these were left out of both before.
- City, country, department and institution are offered as affinity sources
  only when core would show them to the user: department and institution when
  the site lists them in *Show user identity* and the user holds
  `moodle/site:viewuseridentity`, city and country unless *Hide user fields*
  hides them and the user lacks `moodle/course:viewhiddenuserfields`. The same
  check masks those values in the distribution log, also in runs recorded
  before this change.
- The README described the plugin as owning no database tables. It now
  describes the audit log, what it keeps and for how long, the
  `viewauditlog` capability and every setting.
- The preview notice said twice that nothing is saved until you apply; the
  footnote now only adds that large runs go to the background.

### Added

- A `LICENSE` file beside `COPYING.txt`, as the plugins directory requires a
  licence file in the package.
- README screenshots of the groups page, the options form, the preview, the
  bulk edit table and the distribution log (`docs/screenshots/`, left out of
  the package with `docs/`).

### Changed

- `lang/pt_br` stays in the repository but leaves the release package: the
  plugins directory accepts only English strings in a package, and translations
  reach sites through AMOS.
- The 5.3 branch is `MATURITY_STABLE` (version `2026100502`), as core 5.3 is a
  stable release; v5.3-r2 is rebuilt from this commit.

## v5.3-r1 (2026100500) - 2026-10-20

Moodle 5.3 branch (`MOODLE_503_STABLE`): version `2026100500` (the 5.3 namespace, `20261005XX`),
release `v5.3-r1`, `MATURITY_ALPHA`, CI against core `MOODLE_503_STABLE`. The code is the 5.2
branch's, unchanged.

### Changed

- With "Ignore users already in the selected groups" turned off, a participant
  who already belongs to one of the selected groups now stays where they are:
  they are never moved or added to another group, and they count as placed.
  Their values still apply to the affinity rules: a keep-apart rule steers the
  others away from a value they hold, and a keep-together rule sends the others
  who share their value to their group. Before, such participants could be
  added to further groups, and a group cluster and a single participant were
  treated differently. The help text says so.
- A group the run distributes into can no longer be picked as a rule source
  with the filter off either: its members stay in it and nobody else holds its
  value, so the rule could never change anything.

### Fixed

- The allocator scored a cluster on a slice that could include members already
  in the group; with current members kept out of the placement that slice is now
  exactly the users who would be written.

### Changed

- Development moves to one branch per Moodle version (`main` tracks 5.2;
  `MOODLE_502_STABLE`, `MOODLE_501_STABLE`, `MOODLE_405_STABLE` and
  `MOODLE_503_dev` carry the others), each declaring a single supported
  version. Releases are named `v4.5-r1`, `v5.1-r1`, `v5.2-r1`.

### Changed

- The code comments were rewritten to say what the code does and why, and every
  comment that contradicted its code was corrected. Comments only; the rebuilt
  `amd/build` source maps and the version bump are the sole non-comment changes.

### Added

- **An existing course group can be an affinity rule source (v2 backlog item 2,
  stage 1).** The source key is `group_<id>` and its value is binary — `'1'`
  for members, empty otherwise — exactly the shape a cohort source already
  had, which is what the recorded use case "keep apart the members of group Y"
  needs. Three decisions from the mockup are implemented; **D (membership
  wording) and E (deleted source group) are not** — both change how *cohort*
  rules read today, so they stay proposals in
  `docs/mockups/rule-source-groups.html` rather than riding in on this change.
  A group rule therefore inherits the cohort rendering as-is.
  - **Picker (decision A):** a bounded menu up to `GROUP_MENU_LIMIT` (25) and a
    debounced search beyond it, backed by the new
    `local_groupdist_search_groups` web service. The never-enumerate rule that
    governs cohorts deliberately does **not** carry over — it exists because
    cohorts are site-level and platforms carry thousands, while groups are
    course-bounded and step 1 already loads every group record of the course to
    validate the destinations. The bound here is about a usable picker, not
    disclosure; 25 is the number the preview already uses as its own group cap.
  - **Self-reference (decision B):** the run WRITES group memberships, so a
    group source reads what the run changes. A destination group used as its
    own source is vacuous *exactly* while "Ignore users already in the selected
    groups" is on — that filter removes every user who could carry the value,
    so the rule matches nobody and the sole trace is one "no value" warning
    naming the whole candidate count. The builder marks those options and
    disables them, watching the checkbox live because it can be unticked after
    a rule was picked, and `options_form::validation()` backstops it with
    `errorruleselfreference`, which names the rule and the group. With the
    filter off the same rule is genuinely meaningful and is accepted: this is a
    conjunction, never a ban on the source.
  - **Authorization (decision C):** the offer set and the submit-side validator
    are one helper, `profilefields::get_source_groups()`, built on
    `groups_get_all_groups()` — the same call the plugin already validates
    submitted *destination* groups against in six places, so a group source is
    never more permissive than a group destination in the same request. One
    case is subtracted on top: appearing in that result is not permission to
    read the group's MEMBERSHIP, and in an `OWN`-visibility group core shows a
    member only their own row, while a rule source exists precisely to expose
    who is in a group. So `OWN` goes for an actor without
    `viewhiddengroups`; nothing is subtracted for `NONE`, which never reaches
    that result without the capability. `groups_get_group()` (no course check,
    no visibility check) and `groups_group_visible()` (the activity groupmode,
    a different axis) are both wrong for this and are named as such in the code.
  - The visibility filtering states all four arms in the plugin rather than
    delegating to `groups_get_all_groups()`, which **fails open on a cold
    cache**: `can_view_all_groups()` warms its `coursehiddengroups` entry, re-reads
    it and discards the value, so a missing entry reports "no hidden groups"
    and the helper returns every group of the course unfiltered. That window is
    one call wide per course after each `purge_all_caches()` — which every
    plugin install and upgrade performs — and delegating would have leaked a
    NONE-visibility group's name to the picker and its whole membership to the
    preview. Pinned by a test that purges the definition first, because
    `create_group()` warms it and the warm path hides the bug.
  - The seed-stamped invisibility rule now has a fourth site: the group value
    column skips memberships stamped `component = 'local_groupdist' AND
    itemid = <this seed>`, so a resumed adhoc apply reads the same values,
    keeps the same fingerprint and completes instead of aborting as stale. It
    can only ever match when the source group is also a destination, and it is
    written unconditionally anyway — the version of that clause that is only
    correct sometimes is the one that rots.
  - `candidates::fetch()`'s source dispatch gained an explicit `KIND_GROUP` arm
    and lost its `else` catch-all, which had been routing any unknown key into
    the cohort lookup — resolving to cohort 0, matching nobody and producing an
    all-empty column with no exception and nothing in the log.
  - Groupings are **not** part of this: their value is which group of the
    grouping you are in, which is keyed *and* set-valued (`{groupings_groups}`
    has no unique constraint on grouping + group), while the allocator holds
    one scalar per (rule, participant). `ruleset::source_groupid()` is anchored
    so `grouping_7` can never be read as a group, and `ruleset_test` pins it.

- **Design round for "group membership as a rule source" (v2 backlog item 2,
  stage 1).** New `docs/mockups/rule-source-groups.html` prototypes an existing
  course group as a third rule source beside a profile field and a cohort —
  source key `group_<id>`, binary `'1'`/empty value, the shape the recorded use
  case "keep apart the members of group Y" needs. It carries five decisions to
  approve before any code is written: the picker is a bounded menu up to 25
  groups and a search beyond (the never-enumerate rule for cohorts does not
  transfer — cohorts are site-level and number in the thousands, groups are
  course-bounded and step 1 already loads every group record of the course to
  validate the destinations); a destination group used as its own source is
  provably vacuous under the default ignore filter and is disabled in the picker
  rather than warned about; the source set is `groups_get_all_groups()` minus
  `OWN`-visibility groups for an actor without `viewhiddengroups`, the one case
  that helper does not already cover; a binary source needs membership wording
  rather than value wording, at five sites — two of which are typed allocator
  warnings rendered independently by the preview and by the log, so missing
  either renderer leaves the two surfaces describing one run differently. It
  also fixes how a cohort rule reads today (`R1 Cohort: X: Cohort: X`, a
  doubled infeasibility warning, and "N participants without a value" for
  people who are simply not members), including retroactively in the log, which
  renders stored facts through current strings — a consequence the mockup states
  rather than hides. And a deleted source group should read as deleted rather
  than as withheld. Groupings are explicitly out of stage 1 — their value
  is keyed *and* set-valued, which the allocator's one-scalar-per-(rule,
  participant) model cannot hold without a change that ripples into the
  violation vector, the contradiction scan, the audit reader and the peer
  buckets. Nothing in the plugin changed: `docs/` is `export-ignore`d, so no
  version bump.

### Fixed

- **Review of the code comments surfaced these defects; each is fixed with a test.**
  - The options form now honours the `maxaffinityrules` setting: both the rule
    builder and the form validation use the configured limit instead of 10.
  - Re-posting `apply.php` after a completed run no longer records a second run;
    the teacher is sent back to the groups page with a warning.
  - An aborted run now marks the memberships an earlier attempt already wrote
    as written, and the owner's message says so.
  - Destination groups are read directly from the course with an explicit
    visibility rule, so a cold hidden-groups cache can no longer expose hidden
    groups to a user without `viewhiddengroups`.
  - The `distribution_applied` event carries restore mappings, so a restored
    log row points at the restored run.
  - `status.php` shows a warning, not a success, when the latest run aborted.
  - Bulk edit validates each cell like core's group form. **`save_group_fields`
    now returns refused cells in a new `errors` list instead of throwing**;
    valid cells of the same call are still saved. Malformed requests still throw.
  - Bulk edit no longer drops edits made while a multi-chunk save is running.
  - Section links in the audit keep the participant search.
  - The preview payload is plain text whatever `formatstringstriptags` says,
    and the existing-member sample reads at most a few rows per group.
  - Badge and warning text colours state a contrast-safe pairing in dark mode.
  - The privacy metadata for `valuesjson` names the group membership flags.
  - The settings modal refuses a number above the storable ceiling even when
    the request posts an inflated hidden maximum, which core's own rule trusted.
  - Field provisioning, the page scripts and the background apply no longer rely
    on 5.x-only core helpers, so the same code runs on Moodle 4.5.
  - Seats are whole numbers, in the inline save and in the group settings modal.
    The non-negative rule applies to seats only; other number fields use their
    own configured minimum. Provider-backed number fields are read-only in bulk
    edit, which also stops the web service from overwriting a computed value.
  - Bulk edit and `save_group_fields` list groups through the same visibility
    rule as the distribution, so a cold hidden-groups cache cannot expose
    hidden groups there either.
  - **Behaviour change:** users without `viewhiddengroups` can no longer
    distribute into groups with the "own" visibility, because the preview would
    show them other members of a group core hides. A task queued before the
    upgrade that targets such a group aborts as stale on retry.
  - A seed that has been spent is never reused for a new plan: its run
    completed, partly completed, or aborted after writing, or memberships
    stamped with it exist in the course (a pending run that wrote, such as an
    interrupted inline apply). Going back from the preview, or posting a
    preview, starts under a fresh seed, and `apply.php` refuses a POST under a
    spent seed. This closes a path that could place a user in two groups.
    **Behaviour change:** repeating the same POST of an inline apply that had
    already committed some memberships is refused with a message to start a new
    distribution; before, it resumed.
  - `status.php` also warns when the latest run is still pending but its task
    has no attempts left, and an exhausted task no longer blocks a new apply.
  - Admin-set names in every plain-text sink (audit, search, preview, bulk
    edit, the settings form picture) go through one helper, so the screens
    keep working with `formatstringstriptags` off.

- **The rule builder's search picker was unusable, and had been since it
  shipped.** Its suggestion list is rendered `position-absolute` and had **no
  CSS rule at all** — no `z-index`, no background, no width, no height bound —
  so up to 20 matches drew as a transparent column roughly a thousand pixels
  tall that ran under the sibling alert and off the fold. An option painted
  beneath other content is not clickable, so on a site past the menu limit a
  chosen cohort could not be changed at all: the only way out was deleting the
  whole rule. Measured on a course with 300 groups and 1999 cohorts: every
  suggestion reported `z-index: auto`, a transparent background, a 102px width
  and no hit at its own centre point. `styles.css` now lays the list out —
  layered, opaque, bounded at 14rem with its own scrollbar, and coloured from
  the theme tokens because 5.1 and 5.2 both ship dark mode.
  - Choosing a value now **replaces** the search box with that value and a
    clear button, instead of leaving an empty box beside it that read as
    "nothing was selected"; clearing brings the box back, so a pick can be
    changed in place.
  - The list closes on an outside click or Escape. Nothing had ever closed
    one: it was shown and then left open until the next full re-render.
  - Pinned by `bootstrap_compat_test`, which is the only gate that reads a
    stylesheet against the markup that needs it, and mutation-checked against
    removing the rule, the `z-index` alone and the `max-height` alone. The new
    Behat scenario covers the pick/clear/re-pick flow but explicitly does NOT
    cover the layout — measured: it still passes with the CSS removed, because
    Moodle clicks through the driver rather than hit-testing the paint.

- **Two mockups had dead JavaScript.** `docs/mockups/affinity-rules.html`
  carried an unescaped apostrophe in a field label (`'Mother's name'`), a hard
  parse error that killed the entire IIFE — so its rule builder, enrolment
  sync, preview tabs and why-boxes had all been inert, in the one file whose
  banner promises "everything is interactive". `docs/mockups/step1-options.html`
  still looked up `#afffield`/`#affmode`/`#affhint` after its affinity section
  became a static rule list; the listener bound to `null` threw and took the
  whole seats wiring below it with it. Both now parse and run, verified per
  file. The same pass finished the English-only sweep both files had been left
  half-way through (field *labels* mirror the shipped `lang/en` string; sample
  *values* stay Brazilian, per `docs/README.md`).

- **A preview that would write nothing now says why.** Zero candidates
  rendered as a row of zeros, one "0 new members" card per selected group and
  a greyed Apply, with no sentence anywhere — and that was only the commonest
  of four ways to reach it. `distribution::noop_reason()` is keyed on
  `memberships === 0`, the same condition that greys the button, and is a
  total function over four disjoint arms, so no sibling state can be added
  later and stay silent: `nocandidates`, `noroom` (matched but nowhere to put
  them), `allplaced` (everyone already sits in the group the plan chose) and
  `nogroups` (the selection was deleted while the preview was open — the web
  service re-intersects against the live groups on every call, so this drifts
  in mid-session). The explanation is a card in the page content, and the
  sample grid is retired only under `nocandidates` and `nogroups`; under the
  other two the cards are the evidence. `apply.php` appends the same reason to
  its "nothing was applied" notice, so the route around the disabled button
  gets it too. New `docs/mockups/step2-preview-empty.html` carries all four
  states plus a control.

- **The empty-roster message names the keep-grouped filter when it is on.**
  A second run over the same groups empties the candidate list by
  construction, which is by far the commonest way to see this screen. The hint
  states that the filter is switched on — a fact — rather than claiming it is
  the cause, which would need a probe.

- **`warningunassigned` no longer blames capacity for something capacity
  cannot fix.** It read "every group is at capacity. Increase seats or
  overbooking", but the same warning fires when the blocker is that the
  participants already belong to every selected group, where raising seats
  changes nothing.

- **The preview recap now names the filters that will actually run.**
  `candidates::fetch()` forces only-active on for anyone without
  `moodle/course:viewsuspendedusers` and makes the future-start relaxation
  inert for them, so the recap omitted the one filter that had narrowed their
  candidate list — which matters most in the state where that list came back
  empty and the new explanation points at the recap.

### Changed

- `distribution::compute_fingerprint()` is now a private **static** method
  called as `self::compute_fingerprint($distribution)`. Behaviour is
  unchanged; the call is only rewritten into a form phpmd can resolve. Its
  `UnusedPrivateMethod` rule follows `$this->` and `self::` invocations and
  nothing else, so the natural `$distribution->compute_fingerprint()` call
  from the static `build()` factory was reported as dead code by
  `mdl ci --strict`. It never was dead: every `build()` runs it, and the
  method IS the staleness fingerprint — deleting it would have silently
  disabled preview-versus-apply staleness detection and the seed-stamped
  resume, leaving `fingerprint` as the empty string that every later
  comparison then matches. Confirmed by mutation: removing the call turns
  four `distribution_test` fingerprint assertions red. The docblock records
  the reason, so the signature is not "modernised" back into a report. The
  same strict run's two genuine `UnusedLocalVariable` findings are cleared
  too — an unused `$DB` in `audit_test::seed()` and an unused destructured
  `$runid` in `backup_restore_test` — so `mdl ci --strict` is clean.

- The options form's **member filter** keeps its unbounded
  `cohort_get_available_cohorts(..., COHORT_WITH_ENROLLED_MEMBERS_ONLY, 0, 0)`
  call, and the reasoning is now written down beside it instead of reading as
  an oversight next to the rule builder's never-enumerate posture a few lines
  below. The two calls filter different sets: the rule builder's is
  `COHORT_ALL` and really would list the platform's whole cohort table, while
  the member filter's `HAVING COUNT(DISTINCT u.id) > 0` narrows to cohorts
  sharing a member with this course's roster. Bounding it was measured and
  rejected — core wraps the grouping in a derived table and orders the outer
  query, so a `LIMIT` bounds only the rows shipped to PHP (354ms unbounded
  against 361ms with `LIMIT 11` at 1M membership rows on PostgreSQL 17,
  identical plans). A cap would buy no query time, hide valid choices, and
  falsify the autogroup parity the section claims; the aggregate is core's own
  — `group/autogroup_form.php` makes the argument-for-argument identical call,
  reached from the same group management page. The comment also records where the bound does
  not hold (the front page, where `get_enrolled_join()` skips the enrolment
  join at `SITEID`), and the claim is pinned by a test that goes red if the
  mode is widened.

- `options_form::validation()` now gates a submitted `cohortid` on
  `cohort_get_cohort()` explicitly, the way `apply.php`, `get_preview` and
  `preview_page` already do. The gate is unreachable today — a plain select's
  `exportValue()` silently drops a value matching no registered option, so a
  forged id never reaches `validation()` at all — but that made the option
  list an authorization allowlist by accident of PEAR rather than by decision,
  and the accident would evaporate the moment the element type changed. The
  plugin's `CLAUDE.md` now scopes the never-enumerate rule to rule sources and
  records the member filter as its deliberate exception.

- The distribution log lays its group sections out **three to a row** instead
  of one full-width section each. Percentage flex-basis rather than a grid:
  that is what caps the column count, and it is governed by the container, so
  the block drawer narrowing `#region-main` is handled where a viewport media
  query would fire at the wrong moment. Measured on the real report — three
  columns above about 930px, two down to about 615px, one below (three 19rem
  columns plus two 0.5rem gaps is 928px; two is 616px). The 19rem floor is
  measured too: at 17rem three columns still fit an 860px region and wrapped
  participant names.
- A section card opens with **five participants** rather than twenty, since a
  card is now a third of the page wide. The first "show more" still pulls a
  full twenty, so a fifty-member group is three clicks rather than nine — the
  preview size and the window size are separate constants now
  (`MEMBERS_PREVIEW` and `MEMBERS_PER_PAGE`).
- The "why here?" disclosure is indented under the participant it belongs to,
  and its summary carries **core's own chevron** (`t/collapsedchevron`) rotated
  on open, instead of the browser's default triangle — which did not read as a
  control. Core ships no `<details>` styling at all, so there was nothing to
  inherit.
- The outcome badge now appears only when the outcome is **not** the expected
  one. On a run that worked every row said "written", and a column of identical
  green badges told the reader nothing; `failed`, `no seat`, `no write needed`
  and `planned` still show. The label stays in the web service payload for
  anyone who needs it — the templates simply do not paint it.
- PHPUnit metadata across `tests/` moved from doc-comments to **PHP
  attributes** — `#[CoversClass]` on the class, imported from
  `PHPUnit\Framework\Attributes\`. PHPUnit 11.5.55, which Moodle 5.1 and 5.2
  vendor, raises one test-runner deprecation per doc-comment annotation, and
  PHPUnit 12 drops the form outright; the suite reported 24 of them and now
  reports none. The fleet exception that keeps a class-level `@covers` docblock
  exists only because moodle-cs cannot read attributes on the 4.05 CI leg, and
  this plugin supports 5.1+ only, so it does not apply. `bootstrap_compat_test`
  became `#[CoversNothing]`: it scans `templates/`, `amd/src/`, `classes/` and
  `styles.css`, so no class is under test, and the `@covers` it carried named
  the audit reader — a copy-paste artifact rather than a claim. Verified by
  mutation: a target pointed at a non-existent class raises one PHPUnit warning
  per test, which `--fail-on-warning` turns into a build failure, so a mistyped
  target cannot pass silently.

### Fixed

- The distribution log no longer reports a live group as deleted. The
  "group since deleted" marker asked `groups_get_all_groups()` whether the
  group was still there, and that helper is visibility-filtered the same way
  `groups_is_member()` is: it uses its cache only when
  `can_view_all_groups()` is true, and otherwise returns a group only when its
  visibility is ALL, or the reader is a member and it is MEMBERS or OWN. A
  group set to "Not visible" is absent from it for **every** reader without
  `moodle/course:viewhiddengroups`, member or not, so the report asserted that
  a run had written into a group that no longer existed while the group and
  its memberships were intact — and asserted it per reader, the same run
  reading differently for a manager and for a teacher on a restricted role.
  Whether a group still exists is a fact about the course, not a display
  decision. It is now read straight from the table, which is also one lighter
  query than loading every group record. Filtering bought no privacy here: the
  group's name and its members are rendered from the run snapshot beside the
  badge either way, so nothing that was hidden becomes visible. Found by
  sweeping for the defect class behind the applier fix below, rather than
  reported.
- A membership that already existed could be logged as a failure. The
  non-transactional replay in `applier::apply()` — the path a caught
  `dml_write_exception` falls into, where a duplicate key and a genuine write
  failure (deadlock victim, lock timeout) are indistinguishable by type —
  asked `groups_is_member()` whether the row had landed. That helper is
  visibility-filtered: it short-circuits to a plain `record_exists()` only
  when `\core_group\visibility::can_view_all_groups()` is true, and otherwise
  admits another participant's row only for a group whose visibility is ALL,
  or MEMBERS with the viewer a member too. On a group set to "Only visible to
  members" or "Not visible" it answered "not a member" for a row that plainly
  existed, so a successful write was scored as failed — in the run summary and
  in the audit log. In a feature whose product is an auditable record, the
  record was the thing that was wrong. The probe now reads `{groups_members}`
  directly: this is a write-side integrity check, not a display decision, and
  visibility filtering is the wrong question to ask of it. Display-side uses
  of the helper are untouched — there the filtering is correct, and removing
  it would leak membership of hidden groups.
- The reachability is narrow, and worth stating plainly rather than
  overselling. On a stock site the distributor holds
  `moodle/course:viewhiddengroups` — `local/groupdist:distribute` defaults to
  editingteacher and manager, and viewhiddengroups defaults to teacher,
  editingteacher and manager — so `can_view_all_groups()` is true and the
  plain path is taken. Reaching the filtered branch needs a custom role or an
  explicit prevent, PLUS a target group whose visibility is not ALL, PLUS
  actually entering the replay. What makes it worth fixing rather than noting
  is that the last condition is not independent of the others: core's own
  `groups_add_member()` guards its insert with the same `groups_is_member()`,
  so the same blindness fails to see the existing row, inserts, and raises the
  duplicate key that enters the replay. In that configuration every
  pre-existing membership is mis-scored — not an occasional race, and exactly
  what an interrupted adhoc apply re-attempts on resume.
- Cohort names and rule-source labels are no longer escaped twice, finishing
  the sweep. The most visible instance was the affinity rule builder, the
  first screen of the flow: `rules.js` writes search results with
  `option.textContent`, which does not interpret entities, so a cohort named
  "Ciencias & Letras" was shown to the teacher literally as
  "Ciencias &amp; Letras". The same labels reach the preview payload, the
  recap chips and the audit snapshot, all through Mustache double stashes.
- **Correcting a regression from the previous release entry.** Flipping
  `fields::get_seats_label()` put a raw ampersand into the two places that
  render it unescaped: the "use seats" checkbox label and the no-seats note,
  which core prints through `{{{label}}}` and `{{{element.html}}}`. Measured
  in the rendered form. The label now takes an `$escape` switch — the shape
  core itself uses in `field_controller::get_formatted_name()`, and for the
  same reason — and the options form asks for the escaped spelling. Both
  directions are pinned by tests, because the two spellings are one line
  apart and each looks wrong from the other's point of view.
- The cohort menu on the options form keeps its escaped label on purpose and
  now has a test saying so. It is a real `select`, and core renders a
  select's options through a triple stash, so it needs the opposite treatment
  from the rule-builder list a few lines below it in the same file.
- Existing audit rows keep the escaped spelling of a rule label, and that is
  deliberate. The run log is a snapshot of what things were called at apply
  time, never replayed and never rewritten, and no migration could tell an
  escaped "A & B" from a field genuinely named "A &amp; B" — the escaping is
  not injective. Only labels containing an ampersand are affected, and only
  cosmetically.
- One participant could break the whole distribution preview. Affinity values
  reached the payload straight from `{user_info_data}` with no `format_string()`
  anywhere on the path, into return fields declared `PARAM_TEXT`, whose cleaner
  runs `strip_tags()`; `validate_param()` then throws because the cleaned string
  differs from the original, and the exception surfaces through
  `Notification.exception` — so every page of the preview failed for everyone,
  not just the row at fault. Reproduced before fixing, and the reproduction is
  now three tests.
- The vector is narrower than "any profile field" and worth naming, because it
  is the one that will come back: a **textarea** custom profile field. The
  standard fields self-sanitise — `user_update_user()` puts city, department
  and institution through `core_user::clean_field()` with `PARAM_TEXT` — but
  `profile_field_textarea` declares `PARAM_RAW`, with its own comment reading
  "We MUST clean this before display!", and `profilefields::get_fields()`
  offers every custom field whatever its datatype. So a value holding `<3`,
  `<TI>` or real markup was reachable through ordinary use.
- The values now go through one `display_value()` helper that resolves the
  mapped sources (country, cohort) and otherwise formats the stored text with
  `escape => false` — stripping the markup, which is what makes it passable
  through `PARAM_TEXT`, without reintroducing the double-escaping fixed above.
  `format_string()` strips tags in both escape modes, so the two fixes do not
  fight. This is the treatment `auditreader::display_value()` has always
  applied, which is exactly why the audit report was never affected.
- The group location travels through the same `PARAM_TEXT` field and is now
  formatted with it. That one is defence in depth rather than a fixed crash:
  `customfield_data` declares `charvalue` as `PARAM_TEXT`, so the persistent
  refuses to store a location containing a bare `<` in the first place.
- The seats and location field labels are no longer escaped twice either,
  finishing the sweep the bulk edit row fix started. Measured on 5.2 with a
  field named "Vagas & Lugares": the page carried `Vagas &amp;amp; Lugares`
  in the mass-apply label, the empty-seats filter, the column menu and both
  legend entries, while the column header beside them — fixed in the previous
  change — already carried `Vagas &amp; Lugares`. The same two spellings on
  one screen. The label reaches those five lines as a `{{#str}}` parameter,
  which the string helper renders through a double stash of its own before
  substituting it, and the lambda's return is then inserted unescaped; only a
  real render exercises that, so there is now a test that renders the whole
  page and asserts no name reaches it escaped twice. The selected-groups chips
  on the distribution page had the same defect and are fixed with them.
- The labels are formatted in the system context now, not whatever context the
  page happened to be in. Group custom fields are defined site-wide
  (`group_handler::get_configuration_context()`), so a course-level filter
  override has no business rewriting a global field's name.
- The location label crosses the preview web service unescaped, which is safe
  and was worth confirming rather than assuming: it is declared `PARAM_TEXT`,
  and `clean_param_value_text()` only handles tags and multilang markup — it
  never decodes, re-escapes or doubles an entity. Measured both spellings
  through `clean_returnvalue()`; both pass through byte-identical.
- The bulk edit table's ID number cell now refreshes when the settings modal
  changes it, instead of showing the old value until the page is reloaded.
  The badge exists only when the group has an ID number, so all three
  transitions — changed, cleared, newly set — go through one path that
  replaces the node and re-initialises its tooltip; Bootstrap moves a
  tooltip's title into its own state at init, so updating the attribute in
  place would have left the old text in the tooltip.
- Group names and custom field labels are no longer escaped twice in the bulk
  edit table. `bulkedit_page` formatted them with `format_string()`'s default
  escaping and then handed them to Mustache double stashes, so a group called
  "Ana & Bruno" read "Ana &amp;amp; Bruno" — and read correctly a moment later,
  because `bulkedit.js` writes the refreshed row with `textContent` after the
  settings modal saves. The same group, two spellings, depending on whether
  the page had been reloaded. They are formatted `escape => false` now, which
  is the rule the audit report already follows.

### Changed

- The group settings modal on the bulk edit page now carries **every** element
  of core's group edit form. It was missing the enrolment key, the group
  membership visibility menu and its participation checkbox, the current
  picture and the new-picture upload — so any job that touched one of them
  still had to be finished on `group/group.php`. There was no technical
  obstacle: a `filepicker` posts a draft item id in a hidden input rather than
  a file, and `moodleform::save_temp_file()` reads that draft area, so the
  urlencoded dynamic-form payload carries it intact; the YUI picker and the
  `passwordunmask` widget both initialise because the dynamic-form web service
  renders inside `start_collecting_javascript_requirements()` and the client
  replays the collected footer. Verified live in the modal on 5.2.
- Two defects fell out of the same work. The modal never read the stored group
  messaging state, so the menu always showed "No" and saving an untouched
  form silently disabled an enabled group conversation. And it saved the group
  custom fields twice per submit, once itself and once inside
  `groups_update_group()`, which has always done it; the modal's own call is
  gone and the update now passes `$editform` so core writes the picture.
- Core's rule that a group with members cannot change its visibility or
  participation is reproduced, not bypassed. Core enforces it twice — the form
  freezes both elements, `core_group_update_groups` throws — and this modal is
  reached from a bulk flow where most groups already have members, so it
  freezes them exactly as core does and leaves them editable when the group is
  empty.
- The picture upload is validated, which core's group form does not do. Core
  accepts any file, then lets `process_new_icon()` fail inside
  `groups_update_group_icon()`, and that failure path **deletes the group's
  existing picture**. The upload is now checked twice: the picker offers only
  the extensions `process_new_icon()` decodes (GIF, JPEG, PNG), and validation
  reads the file's own image info before accepting it. Both halves are load-
  bearing. The obvious spelling — core's `web_image` file-type group — is
  wrong: it carries `svg`, `svgz` and `webp`, which GD cannot write here, so
  the picker would have advertised three formats that destroy the picture on
  save (`optimised_image` carries `webp` too). And the picker's own check is
  extension-only, so a text file renamed to `.png` still reached the deletion
  path. Both traps are covered by tests that were mutation-checked against the
  naive allowlist, so neither can be quietly simplified back.
- The enrolment key field is capped at 50 characters, the width of the
  `{groups}.enrolmentkey` column, and the length is re-checked server-side.
  Core's form says `maxlength="254"`, and since the modal is a web service
  endpoint the DOM cap is trivially bypassed — an over-long key would reach
  the column as a raw DML failure instead of a field error.
- The bulk edit table's avatar now refreshes when the modal changes the group
  picture. The two states are different elements — an `img` when there is a
  picture, a span holding the initial when there is not — so the row swaps the
  node rather than setting a `src`.

- Bulk edit no longer offers "Cancel". Cells are written through the web
  service as they are saved, so by the time the footer is reached there is
  nothing a cancel could undo — the control now reads "Back to groups", and
  leaving with cells still unsaved asks first rather than discarding them
  silently. The unsaved-changes counter moved out of the sticky footer into
  the toolbar, where page status belongs; the footer carries action buttons
  only. The remaining "Cancel" on the preview page, which really does cancel
  something, and the new "Back to groups" are both `btn-secondary` rather
  than `btn-link`.
- Contrast fixes in the bulk edit table. The over-capacity badge carried
  `bg-light` with no text utility: Bootstrap 5 defaults `.badge` to white, so
  it rendered white on #f8f9fa at 1.05:1 against the 4.5:1 AA floor (15.37:1
  with `text-dark`). The unsaved-changes accent was the hardcoded `#b25e09`,
  which measures 4.67:1 on the light body but 3.30:1 on the 5.2 dark body;
  it now reads `--bs-warning-text-emphasis`, which flips with the theme
  (8.87:1 and 10.94:1).
- New `bootstrap_compat_test`, the observer none of the existing gates can
  be: phpcs reads PHP, the mustache lint reads structure and stylelint reads
  CSS, so a class name that is illegible or deprecated passes every one of
  them. It asserts that every background utility on a badge states its text
  colour, that no Bootstrap 4 spelling survives (they resolve on 5.x only
  through `bs4-compat.scss`, which Moodle 6.0 removes), and that the plugin
  declares no `--mds-*` property in core's design-system namespace. Each
  assertion was mutation-tested against the defect it exists for.

- The distribution audit log scales to runs with hundreds of groups and
  thousands of participants. The run detail no longer loads the whole run:
  group sections are paged (`$OUTPUT->paging_bar`), each section carries one
  window of participants with a link to that group's own page for the rest,
  and two search boxes filter by participant name (SQL, through
  `\core_user\fields::get_sql_fullname()` so the site's own name format is
  what gets matched) and by group name (matched in PHP against the run's
  stored snapshot — `valuesjson` is never searched, its `json_encode`
  escaping makes a portable LIKE impossible to get right). A new AMD module
  (`local_groupdist/audit`) turns the search into a debounced live filter and
  swaps paged sections in place through two new read web services
  (`local_groupdist_get_audit_sections`, `local_groupdist_get_audit_members`),
  keeping one page of the run in the document at a time; every control it
  drives is a plain form, link or paging bar first, so the report still works,
  and stays bookmarkable, with JavaScript off.
- The "why here?" explanations are now derived for the displayed window only,
  which removes a quadratic blow-up: peers of a value were walked in full for
  every member, and a cohort rule gives every participant the same value, so
  one bucket held the whole run (measured: ~106 s of `fullname()` calls alone
  at 3000 participants). Counts and peer lists remain facts about the whole
  run, not about the window — a keep-together line on page two still reports
  every participant sharing the value.
- Participant names in the audit report link to the user profile and open in
  a new tab, in the run list ("Applied by") and on every participant row.
  Pseudonymised rows and users whose account is gone keep the removed marker
  and carry no link.
- Audit report privacy and rendering fixes found while reworking it: the
  "did not fit one group" warning printed the keep-together value even when
  the rule's source was masked for the reader, and now shows the masked
  placeholder whenever any keep-together rule is masked; the "value hidden
  from you" note is emitted for every participant of a masked rule rather
  than only for those holding a value, which by its presence disclosed who
  had one; group names and rule values are formatted with `escape => false`
  so they are not entity-encoded twice on the way to the screen (a group
  called "R&D" read "R&amp;D"), which also keeps a value containing markup
  passable through the web services' `PARAM_TEXT` fields.

- Affinity now travels as an ordered ruleset (`\local_groupdist\local\ruleset`,
  new value object) instead of the `affinityfield`/`affinitymode` scalar pair,
  across the options object, the preview web service (typed `affinityrules`
  parameter), the preview/apply POST round trip (parallel
  `affinityrulesources[]`/`affinityrulemodes[]` hidden inputs) and the adhoc
  task customdata. No backward compatibility is kept — the plugin has no
  installed base. Rules are validated structurally (source pattern, mode enum,
  no duplicate sources, entries carrying operator keys rejected) with a
  configurable count guardrail (`maxaffinityrules` setting, default 10).
  The options shape also gains `includefuture` (future-start enrolments).
- The allocator is now genuinely multi-rule: keep-together rules AND-combine
  into composite tuple clusters, keep-apart rules are enforced simultaneously
  through per-group held-value sets keyed by (rule, value), groups are chosen
  by a lexicographic violation vector ordered by rule priority, and
  together/apart contradictions are resolved by list position (the winner is
  reported via the new `affinitycontradiction` warning; `novalue` and
  `apartinfeasible` warnings became per-rule). Single-rule behaviour is
  unchanged. Candidates carry one value column per rule (custom profile
  fields are bulk-fetched per rule — no join fan-out) and the fingerprint
  covers every rule's per-user values. The "include future-start enrolments"
  option is now effective: an own active-or-future enrolment predicate
  (agreeing with `get_enrolled_join()`, SITEID exempt) gated on
  `moodle/course:viewsuspendedusers`.
- Cohorts are now affinity rule sources (`cohort_<id>`): a binary membership
  column bulk-fetched per rule — keep-apart separates cohort mates pairwise
  (clique semantics without materialised edges), keep-together clusters them.
  Visible cohorts appear in the source picker ("Cohort: ..." entries); every
  entry point validates cohort sources with `cohort_get_cohort()`, so a
  hidden cohort id cannot become a membership oracle. Cohort membership churn
  between preview and apply shifts the fingerprint like any other rule value.
- The options form's affinity section is now the rule builder from the
  approved mockup: repeatable rows summed with an explicit AND connector,
  list position = priority, reorderable by drag or buttons, mode-coloured
  accents, guardrail-capped (new AMD module `local_groupdist/rules`). The
  member section gains the "Include future-start enrolments" checkbox. The
  preview recap shows one numbered chip per rule; group cards show one badge
  per rule value (keep-apart values highlighted), a "starts <date>" badge on
  future-start members and a per-rule status footer; a new collapsible
  "Rules report" proves each rule globally — value clusters, destination
  groups, split and repeat notes, capped with explicit remainder counts.
  Keep-apart warnings now name the rule's source. Explanatory notes moved
  from the sticky footers into the page content on both the preview and the
  bulk edit screens — the footer carries action buttons only.
- Rule rows scale to large platforms: each row now picks a type first
  (profile field or cohort) and the second control adapts — a field select,
  a cohort select while the platform has at most 10 visible cohorts, or a
  debounced cohort search beyond that (new `local_groupdist_search_cohorts`
  web service applying the same visibility rules as the submit validation).
  Cohorts are never enumerated into the page, and rule validation no longer
  enumerates them either.

### Added

- The audit log now travels in course backups, behind the standard "Include
  course logs" root setting (left out of backups without user data, as
  core does for course logs, and of anonymised backups, which is this plugin's
  own rule because the snapshot values would deanonymise participants). On restore the
  runs are recreated in the target course marked "Restored from backup" (a
  badge in the audit UI): the applier and every participant are remapped to
  the restored users, participants missing from the backup become
  pseudonymised rows (userid zeroed, values blanked), and group references —
  both the per-participant planned group and the snapshot's group ids — are
  remapped to the restored groups, keeping the historical id (rendered as a
  since-deleted group) when a group was not carried over.
- Audit log foundation: every apply now records a snapshot — who ran it, the
  ruleset with labels resolved at apply time, each participant's per-rule
  values (the allocator's own input matrix), the planned group and the write
  outcome per member — in the plugin's first two database tables
  (`local_groupdist_run`, `local_groupdist_run_user`). The
  `distribution_applied` event now points at the run row (objectid). The
  privacy provider grew from preference-only to a full metadata + request +
  userlist provider: exports cover applied runs and participations, and
  deletion requests pseudonymise rows (userid zeroed, values blanked) so run
  shapes stay intact. Lifecycle: course deletion purges the course's runs,
  user deletion pseudonymises, and a daily scheduled task enforces the new
  `auditretentiondays` setting (default 365; 0 keeps forever).
- Audit UI: a "Distribution log" course report (new capability
  `local/groupdist:viewauditlog`, default managers and editing teachers,
  listed in the course Reports section) with the paged run list and a run
  detail rendered entirely from the stored snapshot — rules with their
  apply-time labels, warnings, groups (with a marker when a group was since
  deleted) and per-participant outcomes with plain-HTML "Why here?"
  explanations derived from the stored facts: kept-with counts, the
  separated-from peer list with destinations, and conflict lines. Two
  reader-side overlays only: rule values the viewer may not see are masked
  (label shown, values and value-derived facts hidden), and pseudonymised
  rows appear as removed participants.

- Bulk edit groups: a second action on the group management page opening a
  table of the selected groups — picture, name, ids, member count and every
  group custom field — with inline editing (number/text/select/checkbox),
  mass-apply for the seats field, an empty-seats filter, per-user collapsible
  columns (user preference), floating tooltips on truncated names/idnumbers,
  a dynamic soft-red overbooking indicator on the members column, a
  responsive card layout on narrow screens, and a per-row modal wrapping the
  core group settings (dynamic form). Saves go through the chunked
  `local_groupdist_save_group_fields` web service: only changed cells are
  sent, at most 200 per call, sequential chunks of 100 client-side.
- The distribution UI now echoes the STORED names of the provisioned custom
  fields (set in the provisioning admin's language) instead of translated
  placeholders, so a site provisioned in English shows "Seats" even in a
  Portuguese UI.

### Fixed

- Switching the interface language on the distribution pages no longer
  throws "A required parameter (sesskey) was missing": rendering requires no
  sesskey (form submissions and the apply/save endpoints keep their own
  checks) and a bare GET quietly returns to the groups page.

- Initial implementation (Moodle 5.1–5.2): "Distribute participants" bulk
  action on the course group management page, injected client-side and posting
  the selected groups to the plugin's flow.
- Options form mirroring core auto-create groups (role, cohort, only active
  enrolments, allocation orders) plus: ignore users already in the selected
  groups, affinity by profile field (native + custom; keep together or keep
  apart) and per-group seat capacity with optional overbooking.
- Group custom fields "Seats" (number) and "Location" (text), provisioned
  idempotently against core's group custom field handler; admin setting
  `cleanupfieldsonuninstall` controls whether uninstalling removes them.
- Deterministic preview (web service `local_groupdist_get_preview`): totals,
  typed warnings, member samples per group, lazy-loaded five groups at a time
  up to 25; a fingerprint re-checked at apply time aborts on concurrent
  enrolment or membership changes.
- Apply path: inline up to 500 memberships, otherwise a background adhoc task
  with a stored progress bar (core task indicator); memberships written via
  groups_add_member with component stamping; `distribution_applied` event.
  Interrupted background runs resume idempotently: the recompute ignores the
  run's own seed-stamped writes, so the retried task reproduces and completes
  the original plan instead of aborting as stale.

### Changed

### Fixed
