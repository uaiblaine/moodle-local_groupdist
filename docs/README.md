# local_groupdist — design documentation

## Approved UI mockups

The HTML files under [`mockups/`](mockups/) are the self-contained,
navigable prototypes the flow was designed and approved against.
Open them in any browser; they carry no external dependencies
and follow Moodle Boost's visual language. Every label is in English and
mirrors the shipped `lang/en` string, so a mockup and the screen it stands for
read the same; the plugin itself resolves all labels through its language
packs (`en` + `pt_br`). Sample people and cities are Brazilian, which is the
deployment these screens were designed for.

| File | Screen |
|------|--------|
| [`mockups/step1-options.html`](mockups/step1-options.html) | Step 1 — distribution options form (moodleform sections, seats controls with enable/disable behaviour; the affinity section is the ordered rule list, with the interactive builder prototyped in `affinity-rules.html`; approved 2026-08-11, refreshed 2026-08-20) |
| [`mockups/step2-preview.html`](mockups/step2-preview.html) | Step 2 — preview (recap with one numbered chip per rule, stat tiles, warnings, group cards with capacity meters, per-rule status footer, future-start badges, simulated lazy loading in pages of 5 up to the 25-group cap; approved 2026-08-11, refreshed 2026-08-20) |
| [`mockups/step2-preview-empty.html`](mockups/step2-preview-empty.html) | Step 2 — preview when the run **would write nothing** (2026-08-21). One switcher per reason the builder can report: `nocandidates`, `noroom`, `allplaced`, `nogroups`, plus a control that writes. Each of these used to render as a row of zeros, a grid of "0 new members" cards and a greyed Apply with no sentence anywhere. The sample grid is retired only under `nocandidates` and `nogroups`; under the other two the cards are the evidence and stay |
| [`mockups/distribution-log.html`](mockups/distribution-log.html) | Distribution log — the audit report as built (2026-08-20). Both screens: the run list under Course › Reports, and one run's detail **paged on two axes** — group sections, and participants inside each section — with the two searches filtering live, profile links opening in a new tab, the masked-rule note, pseudonymised participants, the deleted-group marker and the no-JS route into a single group's own page |
| [`mockups/bulk-edit.html`](mockups/bulk-edit.html) | Bulk edit groups (approved v3, 2026-08-12; refreshed 2026-08-20) — table of selected groups with inline custom-field editing, mass-apply for seats, dynamic overbooking indicator on the members column, empty-seats highlighting + filter, collapsible columns menu, floating tooltips on truncated names/idnumbers, per-row "Edit" modal wrapping core's group settings, responsive card layout on mobile. The footer carries "Save changes" and "Back to groups" only — there is no cancel, because saving writes as it goes, and leaving with unsaved cells is confirmed first |
| [`mockups/bulk-edit-columns.html`](mockups/bulk-edit-columns.html) | **Bulk edit at scale** (proposed 2026-12-06; open questions decided by the owner the same day; stage 1 implemented: the Columns menu with sets and "New", the read-only core columns, the preference and its migration): every group field as an optional column, the name editable in the first column, a whole-cell unsaved look with a pencil mark, a show/hide button on each enrolment key, new custom fields marked "New" (choice menu with sets), the Design System filter bar (scope, count, Filters with faceted counts, Columns, search by name), sortable headings, client-side paging over one read of the scope, selection with the bulk dock replacing the Seats apply-to-all card, refused cells and edits kept in hidden columns; live over 312 generated groups with scenario switches and the rejected continuous-scroll variant. Proposal and decisions: [`bulk-edit-columns-proposal.md`](bulk-edit-columns-proposal.md) |
| [`mockups/affinity-rules.html`](mockups/affinity-rules.html) | Multi-rule affinity (approved 2026-08-13) — rule builder (repeatable rows summed with an explicit "AND" connector, list position = priority, drag + button reordering), member enrolment options (new "include future-start enrolments" checkbox, distinct from suspended), preview explainability alternatives A (per-rule badges on group cards), B (per-participant "why here?") and C (per-rule report with clusters/pairs), and the audit log screens (run list under the course Reports section, run detail reading the stored snapshot, reader-side masking, pseudonymised participants, deleted-group marker). Rule rows pick a **type** first (profile field / cohort); the cohort picker is a menu up to 10 visible cohorts and a debounced search beyond that — the mockup has a toggle simulating the large-platform search mode. Section 3 explored the audit log; the built report now has its own prototype in `distribution-log.html` |
| [`mockups/rule-source-groups.html`](mockups/rule-source-groups.html) | **Group membership as a rule source** (proposed 2026-08-21, v2 backlog item 2, **stage 1 — groups only**) — a third rule type beside profile field and cohort, with the source key `group_<id>` and a binary '1'/empty value. Live builder with three simulation switches (a course past the menu limit, the "ignore users already in the selected groups" filter, a role without `viewhiddengroups`), the self-reference trap and how it is prevented in the picker, the visibility matrix deciding which groups may be a source, and today/proposed switches over the preview and audit wording. Carries five decisions: **A (picker), B (self-reference) and C (visibility) are implemented**; **D (membership wording) and E (deleted source group) remain proposals**, because both change how cohort rules read today |
| [`mockups/balance-rules.html`](mockups/balance-rules.html) | **Balance rules** (approved 2026-12-04; ideas credited to local_balancedgroups by Kind of Lost, no code reused) — a third rule mode "Balance across groups" beside keep together and keep apart, with a switch comparing keep apart and balance over 30 participants from one city in 8 groups; the placement key a balance rule adds (a count where keep apart adds 0 or 1); a grade item as a numeric source (balance only, `grade_<itemid>`, `moodle/grade:viewall`) and a trace of its greedy; the per-rule balance tables in the preview's rules report; "Why here?" lines with the grade masked for readers without `grade:viewall`; the proposed strings. Decisions in "Balance rules" below |

The mockups link to each other the same way the real pages flow ("Preview
distribution" / "Back and adjust"). The bottom action bar represents core's
`\core\output\sticky_footer`, which the implemented pages use — and it carries
**action buttons only**: explanatory notes and status counters live in the page
content, which is why the bulk edit footer has no cancel and no counter.

## Design decisions worth knowing

- **Deterministic recompute, no plan storage.** Every preview page call and
  the apply step recompute the full allocation from (options + seed). A
  sha256 fingerprint over every input the plan is a function of — candidate
  ids, their sort keys, each rule's per-user values and each group's
  (id, seats, current members) — is returned by the preview and re-verified at
  apply: any concurrent enrolment/membership change aborts the apply instead
  of silently writing a plan the teacher never saw. **Previews** are still
  never stored; what is stored is the audit snapshot of an *applied* run,
  which is why the plugin owns two tables and ships a full privacy provider
  (export, userlist and pseudonymising deletes) rather than a `null_provider`.
- **"Seats"/"Location" are core group custom fields**, provisioned
  idempotently under a lock into a plugin-managed category. Uninstall
  cleanup is an admin opt-in (`cleanupfieldsonuninstall`), patterned on
  availability_competency's `cleanuponcompetencydeletion`.
- **Entry point is a JS-injected submit button with `formaction`** on
  /group/index.php — the page has no server-side extension point, a button
  with `name="action"` would hit core's unknown-action exception, and GET
  navigation would overflow URL limits with hundreds of selected groups.
- **"Prevent last small group" was deliberately dropped**: core disables it
  in the fixed-group-count mode (the only mode here), and this allocator
  always balances group sizes within one member.
- **Affinity constraints apply to the users being distributed in the run**;
  values of existing group members are not considered (documented in the
  help strings).

## Multi-rule affinity decisions (approved 2026-08-13)

- **Flat ordered rule list, AND only.** Affinity becomes an ordered list of
  rules `(source, mode)` — source is a native user field, a custom profile
  field or a specific cohort; mode is keep-together or keep-apart. Every rule
  always applies (implicit AND); list position is the priority (splits and
  violations hit the lowest-priority rule first). Boolean OR/nesting was
  evaluated against core_availability and rejected: availability trees are
  per-user predicates, affinity rules are pair relations — OR-together forces
  transitive closure (giant clusters), OR-apart has no graph semantics, and
  mixed-mode OR is vacuous. Boolean logic remains reserved (schema version
  hinge `"v"`) for per-rule *scope matchers* in a future version, the one
  place it is well defined. No backward compatibility: the legacy
  `affinityfield`/`affinitymode` pair is removed everywhere.
- **Rule cap is a validation guardrail, not a performance boundary** (default
  10, admin-configurable). Allocation compute is ~linear in rules; the async
  trigger stays the apply write volume. The compute is never parallelised —
  the greedy engine is order-dependent and preview/apply must produce the
  same plan bit for bit.
- **Future-start enrolments option** (`includefuture`): includes enrolments
  that are active but not yet started — distinct from suspended, which stay
  out. Core's `get_enrolled_join()` cannot relax only the time window, so the
  plugin adds its own EXISTS predicate (with the SITEID exemption). Gated on
  `moodle/course:viewsuspendedusers`; inert when "only active" is unchecked.
- **Audit log = a snapshot, not references.** Every apply records who ran it,
  the ruleset with labels resolved at the time, each participant's per-rule
  values and per-member write outcome, in the plugin's first two DB tables.
  Explanations ("why here?") derive from the stored facts, never from
  replaying the engine. Privacy provider becomes full metadata + request +
  userlist with pseudonymising deletes; retention setting + cleanup task;
  purge on `course_deleted` (the recycle bin stores a backup file, not the
  course); entry lives in the course **Reports** section (`coursereports`
  settings-navigation container); the log travels in course backups only when
  "Include course logs" is ticked (excluded under anonymised backups).
- **sticky_footer carries action buttons only** — explanatory notes render in
  the page content area, never in the footer.

## Balance rules (approved 2026-12-04)

Prototype: [`mockups/balance-rules.html`](mockups/balance-rules.html). The ideas
come from [local_balancedgroups](https://github.com/kindoflost/moodle-local_balancedgroups)
by Kind of Lost (GPL v3), which builds new groups balanced by profile fields,
grades and CSV columns through an external optimisation service. Its two
central ideas are adopted here, **reimplemented locally and
deterministically**: no code is taken from it, nothing leaves the site, and
the seed + fingerprint contract above is untouched. The same comparison gave
the preview's **Shuffle again** (after its *Run again*) and the narrower set of
custom profile field types the builder offers; both shipped on their own
(#82, ported in #84-#87). The owner approved decisions A-E on 2026-12-04;
A, B, D and E are implemented (2026100507), and C is implemented (2026100508).

Three points were settled while building it. The ideal is a value's holders
over the number of destination groups, in the preview and in the log alike,
and a cell, a card or the verdict is flagged at two or more from it. Keep
apart drifts only when the groups differ in size (members already there,
clusters placed first): with equal groups it, too, ends 4, 4, 4, 4, 4, 4, 3, 3,
because the largest value is placed first; `allocator_test` measures the
drift case (6, 6, 6, 6, 2, 2, 1, 1 against balance's even spread). And the
"Why here?" line states the group's count and the ideal without the
prototype's "placed where the value was least represented", which a
higher-priority rule or a full group can make untrue.

Six points were settled while building C. The capability is
`moodle/grade:viewall` **and** `moodle/grade:viewhidden`, stricter than the
prototype's `viewall` alone: the rule reads every participant's final grade,
hidden items and hidden grades included, so a reader without `viewhidden`
would learn through the averages what the gradebook hides from them; the one
check (`profilefields::can_read_grades()`; in a course whose own group mode
is separate groups it also asks `moodle/site:accessallgroups`, mirroring the
grader report's scope for a reader without it) gates the builder's offer, the form,
the preview, the apply and the log's masking. The offered items are the
course's value and scale items, category totals and the course total, never
an outcome or a text item, and a scale grade balances by its number (the name
is only shown). The greedy weighs a group's graded count before its running
sum, so "the fewest members" of the prototype means the fewest members with a
grade: participants without one are placed last, add nothing and must not
make a group look fuller to the grades still coming. Numbers enter the
allocator as integers (the grade times 100,000, the column's five decimals),
so no float comparison decides a placement, and the fingerprint covers the
same five-decimal string. And under a keep-together rule the participants
outside any cluster are ordered by the first grade rule too, so the greedy's
"highest value first" still holds for them. Last, the greedy balances sums,
which is balancing averages only while the graded counts are equal: measured
on a real site, twelve participants (one without a grade) over three groups
ended 4, 4 and 3 graded members with averages 67.00, 65.75 and 75.00. A swap
pass per grade rule now follows the placement: it exchanges two participants
placed one by one who hold the same value on every other rule (so no other
rule's counts, no group size and no capacity change; a graded member may go
for an ungraded one only from the group with one graded member more), and
takes an exchange only when it strictly lowers the weighted spread of the
averages, the sum of n × (average − overall)², judged in integers. It ends at
a fixed point or after ten sweeps over the pairs of groups or as many
exchanges as movable participants; the measured case ends at 68.25, 68.75 and
69.33 against 68.73.

- **A. A third rule mode, "Balance across groups".** Keep apart means "never
  two holders of a value in one group", which only holds while a value has at
  most as many holders as there are groups. Past that the allocator reports
  `apartinfeasible` and, once every group holds the value, falls back to the
  smallest group, so 30 participants from one city over 8 groups can land
  8, 8, 4, 4, 2, 2, 1, 1. What the teacher wants then is a proportional
  spread (4, 4, 4, 4, 4, 4, 3, 3), and a checkbox field ("Needs accessibility
  support") only makes sense balanced. Sources: profile fields, cohorts and
  course groups. The `rulesjson` envelope is versioned (`"v"`), so the mode
  lands without a migration.
- **B. Priority and strength.** Capacity stays the only hard constraint. In
  the lexicographic placement key a balance rule contributes how many holders
  of the participant's value the group already has (a count), where keep
  apart contributes held or not (0 or 1); list position still decides between
  rules. Together clusters are placed whole and their members count toward
  the balance.
- **C. Numeric balance by a grade.** A new source type, a grade item (the
  course total included; number and scale grades; needs
  `moodle/grade:viewall`), offered with the Balance mode only. Equal group
  averages through a deterministic greedy: highest value first, to the group
  with the fewest members, ties to the lowest running sum, then a swap pass
  that exchanges participants differing only in that grade while it brings
  the averages closer (see the points settled while building). Participants
  without a grade are placed last and left out of the averages. The grade
  becomes an allocator input, so `compute_fingerprint()` must cover it, and it
  is stored in the audit snapshot: the README's *Data stored*, the privacy
  metadata and the reader-side masking (`grade:viewall`) change with it.
- **D. Balance table in the preview**, one collapsible per balance rule in the
  rules report: groups by values (at most six, then "Other" and "No value"),
  an overall row with counts and shares, a one-line verdict; for a grade, the
  count, average and range per group.
- **E. "Why here?"** for a balance rule names the value, how many holders the
  group got and the ideal share; a grade is masked for readers without
  `moodle/grade:viewall`.

Deliberately not adopted from local_balancedgroups: the external solver (it
would break preview-apply determinism and send data off the site), weighted
priorities (list order stays the priority, which is what "Why here?" can
explain), and creating new groups inside the flow (core's auto-create already
does it, and this plugin fills groups the teacher chose). A CSV file as a
value source stays an open idea: the preview recomputes on every page and the
apply can run in an adhoc task on another node, where the teacher's session
does not exist, so the file would need shared, revisioned storage with its own
retention and privacy cover.

## v2 backlog (recorded 2026-08-13, none scheduled)

Ideas approved for a future major version. Each one was weighed during the
multi-rule design round and deliberately deferred so v1 could ship the flat
AND-only ruleset:

- **Friend-circle chaining (union-find).** Keep-together clusters by
  identical composite value tuples today. A chaining mode would union
  transitive pairs — A–B and B–C put A, B and C in one circle even when A and
  C share no value — via a union-find pass before packing. This is the
  semantics "OR-together" was actually asking for, delivered as an explicit
  per-rule flag instead of boolean algebra.
- **Existing group/grouping membership as a rule source.** "Keep together by
  current group in grouping X" or "keep apart the members of group Y":
  membership columns resolved the same way cohort sources are. **Split into two
  stages. Stage 1 (groups) is implemented; its mockup is the design record:**
  [`mockups/rule-source-groups.html`](mockups/rule-source-groups.html) covers
  **groups** — a binary source, a clean analogue of the cohort one. Two things
  that round settled differently from the sentence above. The *never-enumerate*
  discipline does **not** carry over: it exists because cohorts are site-level
  and number in the thousands, while groups are course-bounded and step 1
  already loads every group record of the course to validate the destinations,
  so the picker is a bounded menu with a search only past 25. And a group source
  reads exactly what the run writes, so a destination group used as its own
  source is provably vacuous, with the ignore filter on or off (since 2026-10-02,
  when the filter off came to keep current members where they are), and is
  disabled in the picker rather than merely warned about. **Stage 2 (groupings) is blocked on
  a modelling decision, not on effort**: "which group of grouping X are you in"
  is a keyed value and a *set*-valued one, because `{groupings_groups}` has no
  unique constraint on (grouping, group), while the allocator holds one scalar
  per (rule, participant) — clusters key on a joined string, keep-apart state
  keys on rule + value. Choose keyed-with-a-tie-break, binary ("are you in
  grouping X at all") or a real multi-value model before writing any code.
- **Per-rule boolean scope matchers.** The one sound place for
  availability-style boolean UX: a matcher tree deciding *which* members a
  rule applies to (e.g. only students with country = BR), while the rule
  itself stays a plain (source, mode) pair. The `rulesjson` envelope is
  versioned (`"v"`) precisely so this can land without a migration.
- **Anti-isolation mode (CATME-style).** Avoid leaving exactly one member of
  a minority value alone in a group (e.g. a single woman on a team): a soft
  constraint preferring two-or-none per group, evaluated after the
  together/apart rules.

## Suited group decisions (approved 2026-12-25)

A fourth rule mode joins what a participant needs to what a group has: parking, step-free access, a venue
for people from another state. The study, its measurements and the interactive mockup are in the
`moodle-dev` repository, `docs/designs/groupdist-proximity.md` (section 8) and
`docs/designs/groupdist-proximity/mockups.html` ("Parking and similar needs").

- **P16: it lives in this plugin alone.** No address, no map service, no companion plugin.
- **P17: ask, do not guess.** The rule reads an answer. What becomes of who has none is a choice of the rule
  (it does not apply, or it applies too), and the preview counts them.
- **P18: a check box or a number.** A number is a supply, used up by the group's current members as well as
  by the run. Empty is none, the opposite of Seats.
- **P19: "Must" may leave somebody without a group.** It is meant for accessibility. Whoever must have
  something is placed first, fewest suited groups first, so that it happens only when there is no place.
- **Owner's correction: "without", and a venue for visitors.** People from another city come mostly by public
  transport and people from another state by plane, so the rule can also send them to the groups that lack a
  field, or to the one marked for them.
- **The log erases a rule's answer with the last participant who had it**, the rule its warnings already
  followed. An answer nobody in the run had stays, since it is nobody's value.
- **Not built: "the others avoid venues with parking".** Simulated in two strengths, it changed nothing once
  the drivers are placed first.

## Nearest group decisions (2026-12-26)

A fifth rule mode sends each participant to the group nearest to an address of their profile. The study, its
measurements, the contract and the interactive mockup are in the `moodle-dev` repository:
`docs/designs/groupdist-proximity.md` (sections 5.3 and 7), `docs/designs/local-address.md` and
`docs/designs/groupdist-proximity/mockups.html` ("The rule, in step 1" and "The preview").

- **This plugin works alone.** The library and the two field types are optional, and only `local\proximity` names them.
  Without them no page of a course mentions the mode; the settings page says in one line what it needs.
- **The address picks the mode.** Two people almost never share an address, so no other mode is offered for one, and one
  rule per distribution goes by distance. The other address fields of the menu wait, disabled and with the reason.
- **"Equally near" is what lets the rules below act.** Two distances are never equal; within the tolerance they count so.
- **Visitors are measured from where they arrive.** The two boxes show only while somebody can be that far. A place that is
  not located is an error of the form, because the run would only warn about it; an empty box is a choice.
- **Fewer than three measured participants tell no distance, to anybody.** The average of one person is that person's
  distance. The run's line leaves such groups out while they hold one or two people together, since the difference
  between the run's figures and the other groups' would be theirs.
- **The line under the rule counts and never names.** Somebody who removed their location is counted with those who have
  none: that they did it is theirs to tell.
- **The preview asks no outside service.** "Locate now" only queues what the library may renew, and shows only when it can.

### "Why here?" by distance (2026-12-26)

- **The log keeps two figures per person, in whole kilometres**: to the group they got and to the nearest one. The
  distances to all the groups would give the home away to whoever reads the table, and the sentence needs no more.
- **Only whoever may read the address reads kilometres.** The preview tells nobody a single person's distance, because it
  can be asked again with a group moved; the log is of runs that were applied, but a role that measures without reading
  addresses still gets no figure there, only the order of the groups. Of somebody who was not measured it reads that the
  log has no distance, and never why: a removed location, a missing one and a visitor read alike, and the two warnings of
  the run are one count for this reader, since a reason counted alone would be the reason of the only one without a place in
  the order. Somebody who may also distribute has seen the reasons counted in the form and the preview, which name nobody.
- **That order is as exact as the run was.** A run applied by a reader of the addresses ordered the groups from the homes,
  not from cells. It is accepted: the group each person got was decided from the same order, and everybody sees that.
- **"Nearer, but full" is recorded, not worked out again**: each group's row says whether it had a place left. With a place
  left the log says that another rule *may* have decided, since it never replays the engine.
- **Groups at the same distance are one place.** Twenty rooms of one venue are the 2nd in order of distance, not the 21st.
- **Hidden groups do not exist for the reader**, as in the rest of the log: the order is counted over the groups they see.
