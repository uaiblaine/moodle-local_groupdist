moodle-local_groupdist
====================

[![Moodle Plugin CI](https://github.com/uaiblaine/moodle-local_groupdist/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/uaiblaine/moodle-local_groupdist/actions/workflows/ci.yml?query=branch%3Amain)

Bulk-distribute course participants into the groups you select — with role and
cohort filters, deterministic preview, per-group seat capacities, affinity
rules and an audit log of every applied distribution.

The plugin adds a **"Distribute participants"** action to the course group
management page (*Participants → Groups*). Select existing groups, choose who
takes part (role, cohort, only active enrolments), how they are ordered
(randomly or alphabetically, like core's auto-create groups), optionally keep
users together, keep them apart or balance them across the groups by a profile
field, a cohort or an existing course group, balance the groups' average
grades by a grade item, or send whoever needs something (a parking space,
step-free access) to the groups that have it, or send everybody to the nearest group when the
optional address plugins are installed (several rules, in priority order), respect each
group's **Seats** capacity with optional overbooking — then inspect a preview
(totals, warnings, sample members per group) before anything is written.

Every applied distribution is recorded in an **audit log** kept in the
plugin's own tables (see *Data stored* below), readable as the course's
*Distribution log* report. Everything else lives in core: "Seats" and
"Location" are provisioned as core **group custom fields**, memberships are
written through core's `groups_add_member()` (stamped with `component =
'local_groupdist'`), and previews are recomputed deterministically from a seed
instead of being stored — a fingerprint check aborts the apply if enrolments
changed since the preview. Large runs (> 500 memberships) apply in the
background with a progress indicator.

A **Bulk edit groups** action complements the flow: a table of the selected
groups for editing the group's name, ID number, enrolment key, visibility,
participation, messaging, seats, location and any other group custom field inline,
with mass-apply, overbooking indicators and a per-row modal carrying every
setting of core's own group edit form.

Screenshots
-----------

*Moodle with the Boost theme and a demo course: 64 students, eight lab benches
with seats and a room, and a lab pair recorded in a custom profile field.*

### The groups page

<table>
<tr>
<td valign="top" width="300"><img src="docs/screenshots/groups-page.png" alt="Course groups page with eight lab benches selected and the Bulk edit groups and Distribute participants buttons under With selected" width="280"></td>
<td valign="top">

Both actions sit under *With selected* on *Participants → Groups* and work on
the groups selected in the list: here the eight empty lab benches. The teams
below them were filled by an earlier distribution.

</td>
</tr>
</table>

### Choosing who goes where

![Distribute participants options: the selected groups, the member filters, random allocation, two affinity rules and the seats option](docs/screenshots/options-form.png)

The chips at the top are the groups the run will fill. *Group members* filters by role and enrolment state. *Allocation* is random or alphabetical, as in core's auto-create groups. *Affinity* is an ordered list of rules: here, keep each lab pair together first, and keep students from the same city apart second. A rule can read a profile field, a cohort or a course group, and the one higher up wins when two of them conflict. *Seats and overbooking* caps every group at its **Seats** field.

### The preview

![Preview: chosen options, totals, warnings count and the Apply distribution footer](docs/screenshots/preview.png)

Nothing is written yet. The preview repeats the options, counts the participants, groups, average new members and seats in use, and lists any warning (a rule that could not be kept, a cluster split for lack of seats, participants left without a group). *Apply distribution* writes exactly this plan. If enrolments or memberships changed in the meantime, it refuses and asks for a new preview.

![Preview sample: each lab bench with its location, a capacity bar, five members with their rule values, and the status of each rule](docs/screenshots/preview-groups.png)

Below the totals, a sample of each group: its location, a bar of members against seats, up to five members tagged with their value for each rule, and one line per rule saying how the group fared.

### Bulk edit groups

![Bulk edit table of six groups with the filter panel open: seats, capacity, members, visibility, picture and shift, each option with its count](docs/screenshots/bulk-edit-filters.png)

Seats, location and any other group custom field are edited inline for every selected group, or set for all of them at once. Only the changed cells are saved. *Edit* opens the group's full settings in a modal.

### Distribution log

![Run detail of the distribution log: who applied it, the rules, and each team with its members and an open Why here? explanation](docs/screenshots/audit-detail.png)

Every applied run is kept as a snapshot: who applied it and when, the rules with their labels at the time, and each group as written. **Why here?** explains each placement from the recorded values: the lab pair that kept two students together, and the students from the same city sent to other teams. The groups and the participants can be searched.

Before the button appears
-------------------------

- The course must have at least one group (the button lives on
  *Participants → Groups* and enables once groups are selected).
- The user needs the `local/groupdist:distribute` capability (granted to
  editing teachers and managers by default, cloned from
  `moodle/course:managegroups`).
- JavaScript must be enabled (the button is injected client-side; the page
  offers no server-side extension point).

Requirements
------------

- Moodle 5.3 (branch `MOODLE_503_STABLE`; releases `v5.3.0.N`). Other Moodle versions have their own branches.

Installation
------------

Install the plugin like any other plugin to folder `/local/groupdist`.

See http://docs.moodle.org/en/Installing_plugins for details on installing
Moodle plugins.

After installation the plugin provisions two group custom fields in a
"Distribution" category: **Seats** (number) and **Location** (text). No
further configuration is required; teachers fill the fields per group under
the group settings.

The plugin needs no other. Three optional ones, installed together, add the
*Nearest group* rule (see below): `local_address`, `profilefield_address` (an
address in the profile) and `customfield_address` (an address of a group).
With them a third group field, **Address**, is provisioned beside the other
two the next time a distribution or the bulk edit page is opened. Without them
nothing in a course mentions the rule; the plugin's settings page says in one
line what it needs.

Usage
-----

### Bulk edit groups

Select groups under *Participants → Groups* and press **Bulk edit groups**:
a table of the selected groups (picture, name, ids, member count and every
group custom field) with inline editing and a dynamic red indicator when a
group's member count exceeds its seats. The bar above the table switches between the selected groups and all
groups of the course, searches them by name, and opens a *Filters* panel, each option with its count and applied as
it is pressed
(seats, capacity, members, visibility, grouping, picture, unsaved changes and
each custom select or check box field); the headings sort the table, which is
paged 30, 50 or 100 groups at a time, and unsaved edits survive all of it. The
rows come from the `local_groupdist_get_bulkedit_rows` web service, which
reads only. A check box on each row selects it, and the first heading's box
selects the whole page; the selection belongs to the page on screen and is
emptied when the page, sort, filters, search or scope change. While rows are
selected, a dock under the table offers **Set a value…**: choose any field the
table edits in place and a value, and it is put on every selected group whose
cell is editable, as unsaved changes that **Save changes** writes like any
other edit (the dialog says which groups it skips and why, and asks first
before turning group messaging on for more than ten groups). A **Columns** menu adds the other group fields as
columns (group name, enrolment key, free seats, description, picture,
visibility, participation, group messaging, groupings, created and modified),
offers three sets (*Distribution*, *Access*, *Identity*) and *Default columns*,
and remembers each user's choice; a custom field added later appears shown,
marked *New*. A password-type text field is the exception, like the enrolment
key: it is no default column, arrives hidden, and its values are in the page
only while its column is shown. Each column but the row's *Edit* can be resized by dragging the
handle at its heading's edge, or from the keyboard (Left and Right move it 16
pixels, Home or a double click restores its default); the widths are kept per
user, and *Reset column widths* in the **Columns** menu puts every column back. The group's own fields are edited in place under the rules of
core's group form: the name (required, unique in the course), the ID number
(unique, and only with `moodle/course:changeidnumber`), the enrolment key (the
site's key policy, unique in the course, and in the page only while its column
is shown), the visibility, participation and group messaging (only where core
lets the user create group conversations). Once a group has members, its
visibility and participation are locked, as core locks them, and a lock button
explains why and how to change them; participation and messaging are not
available under a visibility that hides the membership. Saves travel through a
chunked web service — only changed cells are sent, at most 200 per request,
and a cell the rules refuse is marked and stays unsaved. The per-row **Edit**
button saves the row's unsaved cells first, then opens the group's settings in a modal
carrying every element of core's own group edit form: name, ID number,
description, enrolment key, group membership visibility and participation,
messaging, the current picture and a new-picture upload, plus all custom
fields. As on core's form, visibility and participation are read-only once
the group has members.

### Distribute participants

1. Go to *Participants → Groups* in a course, select one or more existing
   groups and press **Distribute participants**.
2. Choose the options: member source (role, cohort, only active enrolments,
   ignore users already in the selected groups), allocation order (random or
   alphabetical), affinity rules (keep together, keep apart, balance across
   groups or suited group, by a profile field, a cohort or a course group, in
   priority order) and whether to
   respect the **Seats** field, with optional overbooking. Text area and date
   custom fields are not offered, since their values do not group people; a
   checkbox field reads *Yes* and *No*. A profile field is
   offered only when you may see it: custom fields by their visibility,
   department and institution when the site lists them in *Show user identity*
   and you hold `moodle/site:viewuseridentity`, city and country unless *Hide
   user fields* hides them and you lack `moodle/course:viewhiddenuserfields`.
   A grade item of the course (a value or scale item, a category total or the
   course total) can be balanced across groups, so the groups' average grades
   stay close to the overall average; it is offered only to a reader holding
   both `moodle/grade:viewall` and `moodle/grade:viewhidden` (and, in a course
   set to separate groups, `moodle/site:accessallgroups`), and takes no other
   mode. Participants without a grade are placed last. Grades are placed
   highest first, each to the group with the fewest graded members and then
   the lowest sum; participants who differ only in that grade are then
   exchanged between groups while that brings the averages closer, so groups
   ending with different numbers of graded members still get close averages.
   An exchange never changes a group's size or another rule's outcome, and
   never moves a keep-together pair or a participant kept in their group.
3. Press **Preview distribution**: totals, warnings (capacity overflows,
   users without a value in the affinity field, infeasible keep-apart
   constraints) and a sample of members per group, paged five groups at a
   time up to 25. Under the random order, **Shuffle again** draws another
   random order with the same options and shows its plan instead. The
   *Rules report* shows, for each balance rule, how many holders of each value
   every group gets against the ideal (the value's holders over the number of
   groups), flags any group two or more away from it, and each group card names
   its value furthest from the ideal. For every rule, participants kept in a
   selected group (*Ignore users already in the selected groups* off) are
   counted, and a note says how many. For a grade item rule it shows each
   group's graded count, average and range against the overall row, and each
   group card shows its average against the overall one. For a suited group
   rule it shows what each group had, who should go there and who is not served.
4. Press **Apply distribution**. Small runs are applied immediately; large
   runs are queued as a background task with a progress bar. If enrolments or
   memberships changed since the preview, or the plugin was updated with a
   version that places participants differently, the apply refuses and asks for
   a fresh preview. A background run in that situation stops: the participants
   it had already placed keep their groups, and whoever applied it gets a
   message.

### Suited groups: parking, access and similar needs

A **Suited group** rule joins what a participant answered to what a group has.
It reads *whoever's answer **is** (or **is not**) X goes to groups **with** (or
**without**) Y*:

| Case | The participant | The group | Strength |
|---|---|---|---|
| Comes by car | *How will you get there?* is *My own car* | with *Parking spaces* (number) | Prefer |
| Comes from another state, to one venue | *State* is not *SP* | with *For visitors* (check box) | Prefer |
| Comes from another state, away from the parking | *State* is not *SP* | without *Parking spaces* | Prefer |
| Comes by public transport | *How will you get there?* is *Public transport* | with *Station nearby* (check box) | Prefer |
| Needs step-free access | *Step-free access* is *Yes* | with *Step-free access* (check box) | Must |
| Special service in an exam | member of the cohort of that service | with *Special service places* (number) | Must |

- The group side is any **check box** or **number** custom field of the groups,
  filled in the group's settings or for many groups at once in *Bulk edit
  groups*. The setting *Group features to create* makes the usual ones. A number
  is how many people the group serves there; empty or zero is none.
- The participants a group already has use its number too, whoever they are.
- **Prefer** places everybody and says how many went elsewhere. **Must** never
  uses another group: whoever finds no place stays without a group, with a
  warning, so it is meant for accessibility rather than for comfort.
- Ask *how will you get there* close to the event: an answer on the profile gets
  old. An enrolment form that collects profile fields, or a Group choice
  activity whose groups the rule reads, are good places.
- Ask for what a person needs, never for their condition, and keep that field
  visible only to who has to act on it: the rule is offered to nobody else, and
  the distribution log masks it from them.

The rule needs no other plugin and sends nothing to an outside service.

### Nearest group: distributing by distance

With the three optional address plugins installed, a **Nearest group** rule sends
each participant to the group nearest to an address field of their profile. It
measures in a straight line to the group's **Address** field, and one
distribution takes one such rule.

- **Seats** are the only hard limit. Whoever would lose most by missing the
  nearest group is placed first, and participants are then moved and exchanged
  between groups while that shortens the trips. A very long trip weighs more
  than several short ones. Without seats everybody goes to the nearest group and
  sizes can be very uneven.
- **Tolerance** (0 to 50 km, 2 by default) is the step in which distances are
  compared. Groups in the same step are equally near, and the rules below decide
  between them.
- **Visitors**: whoever lives more than a number of kilometres from every group
  (0 to 2000, 100 by default, 0 for never) is measured from where they arrive.
  There are two arrival points, one for people from another city and one for
  people from another state or country: coordinates, a postcode or an address.
  Without the point they need, they are placed by the other rules.
- A participant without a known location is placed last, by the other rules and
  by group size. A group without a located address is used only when the others
  are full. The preview and the log say how many there are of each.
- The rule is offered to whoever may read the address field, by its visibility,
  and may see the groups' custom fields. A role with `local/address:usedistance`
  (a capability of `local_address`, given to no role by default) may use the rule
  without reading addresses: every home then counts as the centre of a cell of
  about one kilometre. No other rule mode reads an address.
- Under the rule, the form says how many of the participants and groups are
  located, for the role, the cohort and the enrolments chosen above. *Locate now*
  appears when some locations have expired and the site can renew them; it queues
  the renewal in the background.
- The preview's *Rules report* shows for each group how many participants were
  measured, how many are in their nearest group, and their average and longest
  distance in whole kilometres. With fewer than three measured participants no
  distance is shown, to anybody, so that no figure is one person's.
- The distribution log explains each participant's place under *Why here?*: about
  how many kilometres their group is from the address, or from where visitors
  arrive, and which nearer group was full, had a place left or counted as equally
  near. Only whoever may read the address field reads kilometres there, where they
  were measured from and why an address was not measured. A role that may only
  use a distance reads the order of the groups, and one count of who was not measured.
- Nothing is sent to an outside service while a distribution is previewed or
  applied. A location that changes or runs out after the preview makes the apply
  ask for a new one.

### Distribution log

*Distribution log*, under the course's *Reports*, lists every applied run (who ran
it, when, the options, the outcome) and opens each one: the groups as written,
each participant with their rule values and the reason they were placed there,
with searches over participants and groups. Values of a rule whose field the
reader may not see are masked; a grade item rule's grades and averages are
masked for a reader lacking `moodle/grade:viewall` or `moodle/grade:viewhidden`,
or lacking `moodle/site:accessallgroups` in a separate-groups course. A group or
cohort rule the reader may not see reads "A group hidden from you" or "A cohort
hidden from you". A rule on a password text profile field is masked for every
reader. Destination groups the reader may not see (hidden groups, and a
members-only group to a non-member) are left out with their participants.

The log is read by holders of `local/groupdist:viewauditlog` who enter the
course as staff (an active enrolment, or a role that views the course without
one); in a course whose group mode is separate groups, `moodle/site:accessallgroups`
is needed as well. A run restored with its course points its group rules at the
restored groups; grade item rules are masked after a restore, and profile field
and cohort rules too when the backup comes from another site.

Settings
--------

- `cleanupfieldsonuninstall` (default off): when enabled, uninstalling the
  plugin removes the provisioned group custom fields (*Address* among them) together with the values
  stored for every group.
- `auditretentiondays` (default 365): audit runs older than this are deleted by
  the daily *Clean up expired distribution audit runs* task; 0 keeps the log
  forever.
- `maxaffinityrules`: the most affinity rules one distribution may carry.
- `featurefields` (default none): the group custom fields to create for the
  *Suited group* rule: parking spaces, motorcycle and bicycle places, special
  service places and computers in the room (numbers), and a station nearby, a
  drop-off area, a late start, for visitors and step-free access (check boxes).
  Each one ticked is created when the page is saved. Unticking one deletes
  nothing.

Capabilities
------------

- `local/groupdist:distribute` — run distributions. Cloned from
  `moodle/course:managegroups`; carries `RISK_PERSONAL` because the preview
  lists profile-field values of the candidates.
- `local/groupdist:viewauditlog` — read the distribution log of a course
  (editing teachers and managers by default); carries `RISK_PERSONAL` because
  the log keeps each participant's rule values. In a separate-groups course the
  log also needs `moodle/site:accessallgroups`.
- `moodle/grade:viewall` and `moodle/grade:viewhidden` (core) — both are needed
  to offer, preview, apply or read a grade item rule, since its values are every
  participant's final grade, hidden ones included. Editing teachers hold both by
  default; a role without `moodle/grade:viewhidden` sees no grade items.
- `local/address:usedistance` (of the optional `local_address`) — lets a role
  use a nearest group rule on an address field it may not read, with homes
  measured from cells of about one kilometre.
- `moodle/site:accessallgroups` (core) — also needed for a grade item rule in a
  course whose group mode is separate groups, as in core's grader report, which
  shows a reader without it only their own groups' participants. Editing
  teachers hold it by default.

Data stored
-----------

The plugin keeps personal data in two tables, the audit log:

- `local_groupdist_run`, one row per applied distribution: the course, the
  user who applied it, the options and rules (with their labels as they were),
  the groups with their visibility and, under a suited group rule, what each had
  of the field asked for and how many participants it served, the warnings, the outcome and the time. A
  warning can name a rule value (a value keep apart could not spread, a keep
  together cluster that was split), and a suited group rule names the answer it
  looks for. A nearest group rule keeps its tolerance, the distance past which somebody
  is a visitor, its two arrival points and whether each group had a location and was
  full. The log keeps an answer or a value while a participant of the run still has
  it, and erases it with the last one who did. An answer no participant of the
  run had is nobody's value and stays with the run. A distribution applied in
  the background also carries its options in core's task queue until it ends
  (up to four weeks, core's default, when it keeps failing).
- `local_groupdist_run_user`, one row per participant of a run: the user, their
  value for each rule at apply time (profile field values, cohort and group
  membership flags, the final grade of a grade item rule), the planned group and whether
  the membership was written. For a nearest group rule the value is never the address: it
  is how many whole kilometres the participant was from their group and from the nearest
  one, whether that was measured from their address or from where visitors arrive, and
  which groups were nearer; or that no distance was measured, because the address had no
  known location, or was far from every group with no located arrival point for it. When a participant later removes their
  location or address, these figures stay in the runs already applied, like any other
  value, until the run is removed.

Rows are kept for `auditretentiondays` days (365 by default; 0 keeps them
forever), removed with the course, and pseudonymised when a user is deleted. The plugin also writes the group
memberships of each run into core's `groups_members` table, stamped with its
component (a backup with users carries them, and a restore writes them back with
the same stamp), and stores two user preferences, `local_groupdist_bulkedit_columns`
(the columns the user shows on the bulk edit table and the custom fields the
user has seen there) and `local_groupdist_bulkedit_widths` (the widths, in
pixels, the user gave those columns), each kept until the user changes it or is
deleted, and removed when the plugin is uninstalled. Upgrading
from an earlier release moves the old `local_groupdist_bulkedit_hiddencols`
preference into it and removes the old one.

All of it is covered by the Privacy API: a data request exports the user's
runs, participations and the memberships the plugin added, with the messages of
those groups' conversations; a deletion request removes those memberships and
the user's data in those conversations, and pseudonymises the audit rows (the user id is
zeroed and the values are blanked), so the counts of the remaining
participants stay intact.

For other plugins
-----------------

Other plugins can read the Seats capacity without depending on this one:
`\local_groupdist\seats::for_groups($groupids)` returns, for each group, the
declared seats (`null` when the group declares no limit or the field does not
exist) and the current member count (every member, whatever their role, the
number the bulk edit page compares with the seats). Check
`class_exists('\local_groupdist\seats')` first, so a site without this plugin
simply has no seats.

Limitations
-----------

- Affinity (keep together, keep apart, balance) considers the participants of the
  current run. With *Ignore users already in the selected groups* off, a
  participant already in a selected group stays there and their values bind
  the others; members the role or cohort filter leaves out are not taken into
  account.
- The preview pages through at most 25 groups; applying always covers every
  selected group.
- A grade item rule reads the final grades the gradebook has stored. A category
  or course total awaiting a regrade still holds its last computed value: open
  the course's gradebook first, which recomputes it, then preview.

Design documentation, including the approved UI mockups, lives under
[`docs/`](docs/) (excluded from release packages).

Translations
------------

The English strings and the Brazilian Portuguese translation (`lang/pt_br`) are
maintained in this repository and ship in its downloads and release zips. The
package in the Moodle plugins directory carries English only, as the directory
requires; sites that install from there get the translation through
[AMOS](https://lang.moodle.org/).

Acknowledgements
----------------

Some ideas come from
[local_balancedgroups](https://github.com/kindoflost/moodle-local_balancedgroups)
by Kind of Lost (GPL v3): the **Balance across groups** rule mode and the
preview's balance table follow its balancing by category and its per-field
balance table, the preview's **Shuffle again** follows its *Run again*, and the
choice of which custom profile field types can be a rule source follows the
types it balances on. No code was taken from it: this plugin computes every
distribution locally and deterministically, from its own allocator, and sends
nothing to an outside service.

License
-------

This plugin is licensed under the [GNU GPL v3 or later](http://www.gnu.org/copyleft/gpl.html).

Copyright: 2026 Anderson Blaine
