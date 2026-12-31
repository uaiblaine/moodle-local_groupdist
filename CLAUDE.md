# Claude instructions for `local_groupdist`

This file is auto-loaded as context whenever Claude works in this plugin's
directory tree. **Fleet-wide standards live in `~/dev/CLAUDE.md`** (coding
style, CI gates, lang-string rules, the `mdl` environment, git rules) — do not
repeat them here. This file keeps only what is true for this plugin.

Plugin context: a Moodle **local** plugin ("Group distribution") that adds a
"Distribute participants" bulk action to the course group management page,
distributing enrolled users into the SELECTED existing groups with role/cohort
filters, autogroup-style allocation orders, affinity rules over a profile
field, a cohort or an existing course group (keep-together / keep-apart) and
per-group seat capacity + overbooking. It
owns **two database tables** — the audit log (`local_groupdist_run` +
`local_groupdist_run_user`), a per-apply snapshot of who ran it, the rules
with labels resolved at the time and each participant's rule values and
write outcome. Everything else lives in core: "Seats"/"Location" are core
*group custom fields* it provisions, memberships live in `{groups_members}`,
and previews are recomputed deterministically (seed + fingerprint), never
stored. Privacy is a full provider (export + pseudonymising deletes) plus
the bulk-edit column preference. Each branch supports exactly one Moodle
version (see "Branches and releases"; `$plugin->supported = [N, N]` in its own
`version.php`). CI is the moodle-an-hochschulen reusable workflow: one job for
that branch's core in `.github/workflows/ci.yml` — **update it when
`supported` changes**. Development happens on the stack of that version; each
branch is its own checkout (`moodle-local_groupdist` for `main`,
`moodle-local_groupdist-<n>` for the others), mounted at `local/groupdist` by an
explicit line in `~/dev/moodle-dev/plugins.conf`.

## Agent orchestration budget (fleet rule, repeated here on purpose)

Section 6 of `~/dev/CLAUDE.md` (`moodle-dev/CLAUDE.fleet.md`) is the authority and says why.
This short copy reaches sessions that do not load that file: cloud sessions and checkouts
outside `~/dev`. Every subagent gets the model and effort of its role from its agent
definition, and none runs on the session model.

| Role | model | effort | agent |
|---|---|---|---|
| Mechanical sweeps, greps, renames, counts, log reading | `haiku` | `medium` | `fleet-sweeper` |
| Checklists against evidence (handoff counts, spec lines against a sweep log, lang lockstep) | `haiku` | `high` | `fleet-checker` |
| Readers, measurers, graders | `sonnet` | `medium` | `fleet-reader` |
| Refuters and verifiers of a blocking finding | `sonnet` | `high` | `fleet-verifier` |
| Well-scoped implementation (established cause, settled design, written recipe) | `sonnet` | `medium` | `fleet-fixer` |
| Non-trivial implementation (open design, several files, long tasks) | `opus` | `medium`, `high` for tier 3 | `fleet-implementer` |
| Consolidators, critics, estimators, ADR and documentation drafters | `opus` | `medium` | `fleet-synthesist` |

- Launch the `Agent` tool with `subagent_type: "fleet-*"`; the definition carries the role's
  model and effort (`mdl claude-setup` installs them). Where they are not installed, pass
  `model` and `effort`. Aliases only; never `fable`; raise an implementer to `high` for a tier-3
  change (SQL, upgrade steps, privacy, web services, authentication, capabilities, file serving),
  to `xhigh` only for a long-horizon task whose prompt says why; never `xhigh`/`max` on Sonnet or
  Haiku.
- No long command inside a subagent: `mdl ci --matrix`, `mdl mutate` and Behat run from the
  main session in a background Bash command; a subagent runs the fast gate its prompt names and
  reports the command with its counts.
- Workflows only on the user's opt-in, every `agent()` with `agentType: 'fleet-*'`, under 10
  agents. Advisor off by default.
- Check once, in proportion: the tests of what you changed once, the tier's gate once on the
  final head, no benchmark or re-run of a passing test unless asked. Checks a rule requires
  (refusal tests, mutation sweep) stay, and a tier-3 change or a bug that is hard to reproduce
  gets as much checking as it needs.
- Do what was asked; list other work worth doing at the end and leave it alone. The same defect
  at a sibling is part of the fix.
- Think independently: another agent's finding or objection is a claim to check against the
  source, not an order, and only the owner authorises a commit, a push or a merge.

## Commands

```sh
mdl ci moodle-local_groupdist            # full CI locally before any push
mdl phpunit m501 local_groupdist         # targeted tests (also run m502)
mdl behat m501 @local_groupdist          # Behat smoke tests
mdl grunt m501 local/groupdist           # rebuild amd/build (commit with src)
mdl purge m501                           # after PHP changes that affect output
```

## Code layout

```
distribute.php               Step 1+2 controller: options form POST target and
                             preview renderer (sticky_footer with apply/back)
apply.php                    Step 3: fingerprint re-check, inline vs adhoc
status.php                   Background apply progress (core task_indicator, or
                             local/stored_progress.php where core lacks it)
audit.php                    Distribution log course report: run list + run
                             detail from the snapshot, both paged, with the
                             two searches and a pinned-group view (gate:
                             auditaccess::require_read)
bulkedit.php                 Bulk edit page shell (the bar's place and data, headings,
                             pager); ?scope=all needs no selection
                             (gate: access::require_manage_groups)
lib.php                      local_groupdist_user_preferences() (column prefs)
classes/
  hook_callbacks.php         before_footer_html_generation → injects the button
  local/options.php          Canonical option value object (form/WS/task shape)
  local/ruleset.php          Ordered affinity ruleset value object (pure; the
                             POST transport is affinityrulesources[]/modes[])
  local/candidates.php       One-query candidate fetch (enrol+role+cohort+affinity)
  local/auditreader.php      Paged/searchable reader over one run's snapshot
                             (windows + the "why here?" peer facts)
  local/auditaccess.php      The one rule of every audit door (page, WS, nav
                             link, status button): capability, active way in
                             as staff, accessallgroups under SEPARATEGROUPS
  local/allocator.php        Pure deterministic engine (no DB) + typed warnings
  local/allocation.php       Allocator result value object
  local/distribution.php     Builder: groups+fields+counts+allocation+fingerprint
  local/applier.php          Chunked transactional writes via groups_add_member
  local/fields.php           Group custom field provisioning + bulk readers
  local/access.php           The door rules (may_distribute, may_manage_groups,
                             enters), the options rule, the role menu and the
                             course apply lock
  local/features.php         Group custom fields a suited rule can ask for, what each
                             group has of them, and the presets the plugin can create
  local/suitedtext.php       The words of a suited rule, for the preview and the log
  local/proximity.php        The one door to the optional address plugins: whether they are there, who
                             may measure from an address and how exactly, distances and coverage
  local/nearesttext.php      The words of a nearest rule, for the preview and the log
  local/nearestrecord.php    What the log keeps of one participant under a nearest rule
  local/profilefields.php    Affinity source enumeration and authorization —
                             fields, cohorts and course groups (visibility-filtered)
  local/plaintext.php        The one helper behind every plain-text sink for
                             admin-set names (see the escaping gotcha)
  local/stored_progress.php  Stored-progress bar for a core without the 5.x task
                             indicator (the 4.5 arm; core's API is used elsewhere)
  external/get_preview.php   Paged preview WS (recomputes per call)
  external/get_audit_sections.php One page of a run's group sections (search)
  external/get_audit_members.php One window of one section's participants
  external/audit_ws.php      Shared audit WS preamble + member return shape
  external/search_cohorts.php Cohort search for the rule builder (cohorts are
                             never enumerated; menu <= 10, search beyond)
  external/search_groups.php Course group search for the rule builder (groups
                             ARE enumerated; menu <= 25, search beyond)
  external/get_address_coverage.php / locate_addresses.php How many participants and groups a
                             nearest rule could measure (counts), and the renewal of the expired
                             locations; both enter through address_ws::resolve()
  external/save_group_fields.php Chunked bulk-edit save (dirty cells only,
                             MAX_CHANGES=200 per call; client chunks at 100);
                             cells named core_<field> or cf_<shortname>;
                             refused cells come back in an `errors` list
  external/get_bulkedit_rows.php The bulk edit rows of one scope (selected|all),
                             read only, ids capped at MAX_GROUPIDS (5000),
                             built by bulkedit_page::build_rows()
  local/group_rules.php      The rules of core's group form for a group's own
                             fields (name, ID number, key, lock, visibility),
                             asked by the inline save AND the settings modal
  output/bulkedit_page.php   Shell context, scope_groups()/sort_groups() and the
                             row builder (the rows web service and the settings
                             modal's one-row refresh both call build_rows())
  form/group_settings_form.php Dynamic-form modal carrying every element of
                             core's group edit form (see the gotcha below)
  task/apply_distribution.php Adhoc apply with stored progress
  event/locations_requested.php "Locate now" queued something (a count, nobody's id)
  event/distribution_applied.php One event per applied run (objecttable the run,
                             with restore mappings)
amd/src/index_button.js      Injected formaction submit button on group/index
amd/src/bulkedit.js          The bulk edit table: model, editors, saving, dock
amd/src/bulkedit_bar.js      Fetches and mounts the filter bar on that page
js/esm/src/bulkeditbar.ts    The bar's entry point and the filters' rule (Jest: js/esm/tests)
amd/src/preview.js           Preview hydration + lazy load (pages of 5, cap 25)
amd/src/audit.js             Audit report: debounced live search (the last
                             request is the one drawn), paging bar
                             intercepted in place, per-section member windows
templates/                   preview shell, stats tiles, group cards, skeleton,
                             sticky footer actions, selected-groups chips
docs/                        Approved HTML mockups + design decisions (export-ignored)
```

## Branches and releases

One branch per Moodle version, in the Boost Union style:

| Branch | Moodle | Core branch in CI | `$plugin->version` | Notes |
|---|---|---|---|---|
| `main` | newest supported stable (5.3) | `MOODLE_503_STABLE` | `20261005XX` | always the same commit as `MOODLE_503_STABLE`; all development lands here first |
| `MOODLE_503_STABLE` | 5.3 | `MOODLE_503_STABLE` | `20261005XX` | `MATURITY_STABLE` since v5.3-r2 (2026100502), core 5.3 being a stable release |
| `MOODLE_502_STABLE` | 5.2 | `MOODLE_502_STABLE` | `20260420XX` | |
| `MOODLE_501_STABLE` | 5.1 | `MOODLE_501_STABLE` | `20251006XX` | |
| `MOODLE_405_STABLE` | 4.5 LTS | `MOODLE_405_STABLE` | `20241007XX` | PHPUnit 9: class-level `@covers` and `@dataProvider` docblocks, no attributes |

- A fix lands on `main` first and is cherry-picked to the older branches.
  `version.php` and `.github/workflows/ci.yml` **diverge on purpose**: when a
  cherry-pick conflicts there, keep each branch's own values.
- Release strings are `v<major>.<minor>.0.<N>` (`v4.5.0.3`, `v5.1.0.4`,
  `v5.2.0.4`), `N` counted per branch and continued from the older
  `v<major>.<minor>-r<N>` tags, which stay as they are (Composer rejects them);
  `$plugin->release` carries the same string as the tag. A tag triggers the
  moodle.org and CAMP release workflows, so none is pushed without the owner's
  instruction.
- **`$plugin->version` is a number per branch, in the namespace of its Moodle version**
  (the pattern Boost Union uses). moodle.org needs a different number for each
  Moodle-specific release and ignores `$plugin->release`. The first eight digits are the
  branching date of the core the branch targets and the last two are a counter: 4.5 is
  `20241007XX`, 5.1 `20251006XX`, 5.2 `20260420XX`, and 5.3 `20261005XX` (the 5.3.0
  core version). A branch's first release uses its `$plugin->requires` value
  (counter 00), and every later change that needs a bump (a table, a service, a cache,
  a hook, a rebuilt `amd/build`, anything Moodle must notice) adds 1 to **that branch's**
  counter only. A newer Moodle's namespace is always higher, so a site that moves from 4.5
  to 5.1 to 5.2 swaps branches without Moodle seeing a downgrade. Upgrade steps in
  `db/upgrade.php` live in the same namespace: a step carries a number of its own branch,
  never of another's, and `install.xml`'s `VERSION` is the editor's save stamp, left
  identical on every branch. A fix cherry-picked to another branch keeps that branch's own
  `version.php`, then adds 1 to its counter in the same commit.
- Each branch that a stack mounts has its own checkout: `~/dev/moodle-local_groupdist`
  holds `MOODLE_502_STABLE` (m502, m502b), `-503` holds `MOODLE_503_STABLE` (m503,
  m503b), the same commit as `main`, and `-501` and `-405` the older branches. Run
  `mdl ci <checkout> --matrix --behat` from the checkout of the branch under test.

## MDL Shield reviews

Pull request reviews by MDL Shield are **manual only**. Comment `!mdlshield review` (what is
new since the last review) or `!mdlshield review full` (the whole pull request) on a pull
request; the commands work for the repository owner and the `trusted_users` of
`.mdlshield/config.yml`, and a forced command ignores the filters and a draft's silence.
Nothing runs on its own because `include.branches` names a branch no pull request targets
(a non-empty include list is a requirement; an empty one was measured NOT to stop automatic
reviews).

- **A review is a counted resource, so ask for one on purpose.** The monthly quota is shared by every
  repository, and only a completed review uses one. The owner posts the command; a session never
  does without being told to for that pull request. Keep a pull request at or under **3,000 effective
  changed lines** (additions plus deletions after `exclude.paths`; the limit is MDL Shield's own
  and 12,000 is the hard one, forced reviews included): `mdl mdlshield size <repo-dir>` estimates it.
  One `review full` per pull request, after the local matrix is green. The rule and its reasons are
  in the fleet CLAUDE.md (section 4, "MDL Shield review budget").

- `.mdlshield/config.yml` and `.mdlshield/context.md` are read **from the default branch
  only** (`main`), so a pull request cannot change the rules that judge it. Both are
  `export-ignore`d and never reach the release zip. The file overrides the website for each
  key it names; an invalid file stops reviews for the repository until it is fixed, and an
  unknown key only raises a warning on the summary comment.
- **One Moodle version per repository.** There is no per-branch mapping, so the file pins
  `moodle.versions: ["5.3"]` (the `main` line) and a pull request that targets
  `MOODLE_502_STABLE`, `MOODLE_501_STABLE` or `MOODLE_405_STABLE` is reviewed against the 5.3
  core. Read a finding about a core API on those branches with that in mind.
- `fail_on.severity` is `high`: the check fails on an open finding at or above it. Code
  quality findings never block, only security findings do.
- The context file is project knowledge that **influences** the reviewer and is not a
  filter. Keep it in step with the code it states: capabilities, the web service list and
  the two sink spellings. The website's own review context is replaced entirely by this
  file, not merged.
- On the website the repository still needs *Enable pull request reviews* and a granted
  preview access; the file cannot do either.

## Architecture gotchas

- **Affinity is an ordered ruleset, not a field+mode pair.** Rules are
  `(source, mode)` entries summed with implicit AND; list position = priority:
  together rules cluster by the composite value tuple, apart rules share
  per-group held-value sets keyed `(rule, value)`, group choice minimises the
  lexicographic violation vector in priority order, and together/apart
  contradictions are decided by list position (warning `affinitycontradiction`
  names the winner). Transport: WS `affinityrules` is a typed multiple structure;
  the POST round trip flattens to parallel `affinityrulesources[]` /
  `affinityrulemodes[]` scalar arrays (nested arrays are not
  `optional_param_array`-able). `ruleset` stays pure — the `maxaffinityrules`
  guardrail is resolved by the caller, and the site-setting lookup is skipped
  for single-rule input so `basic_testcase` suites stay DB-free. Entries
  carrying operator keys are rejected by design (modes never inside a tree).

- **The injected button must stay a `type="submit"` with `formaction` and NO
  `name` attribute.** group/index.php throws `moodle_exception('unknowaction')`
  for any unknown `action` value (index.php:172), and GET navigation overflows
  URL limits with hundreds of `groups[]` ids. The POST carries `groups[]`,
  `id`, `sesskey` natively.
- **Hook guard order matters**: `before_footer_html_generation` runs on every
  page — check `pagetype === 'group-index'` first, then
  `pagelayout === 'standard'` (redirect interstitials keep the pagetype), then
  context/capability. `$PAGE->requires->css()` and `add_body_class()` throw at
  footer time; CSS lives in styles.css.
- **Determinism is the contract**: preview WS calls and the apply recompute
  the same allocation from (options + seed). Anything that would make
  `distribution::build()` non-deterministic (unordered iteration, time(),
  unseeded rand) breaks preview-vs-apply equality. The fingerprint must cover
  EVERY input the allocator's output is a function of: candidate ids, their
  sort keys (name/idnumber — they order the list AND the shuffle's input
  permutation), affinity values, and per-group (id, seats, current count,
  existing-member set). Adding an allocator input without adding it to
  `compute_fingerprint()` reopens the silently-different-plan hole the review
  caught. A change to the allocator itself moves no input, so the fingerprint
  also covers `allocator::VERSION`: raise it whenever the same inputs give
  another plan (`allocator_test` holds a digest of its plans per version and
  fails otherwise). Apply and the adhoc task refuse on mismatch — the task must NOT
  throw on mismatch: core retries a failing adhoc task up to its attempt
  limit (12), and it would fail the same way each time.
- **A script draws only the answer to its last request.** `preview.js` (`state.load`,
  raised by a shuffle), `audit.js` (`state.request`) and `rules.js`
  (`state.searchrequest`, `state.renders`) number their requests and check the
  number after every await before drawing, storing or reporting; a busy flag
  that ignores the newer request is the defect this replaced. `rules.js`
  replaces its rows on every change, so each action that removes or disables its
  own control passes `render()` where the keyboard goes. Held by
  `tests/local/client_source_test.php`, which reads the sources.
- **A control that works keeps the focus.** A browser drops the focus of a control
  that is disabled, hidden or removed onto `<body>`. `preview.js` marks its buttons with
  `aria-disabled` (`setBusy()`, `onPress()`) and never sets `disabled` on a pressed one;
  where the answer removes the control (the last page of groups, a page link or the last
  "show more" of the log), the script asks where the focus is **before** the swap and moves it
  to the first group or member brought, only if the control had it. Those targets carry
  `tabindex="-1"`. Same test file.
- **The preview's footer never wraps**: core's sticky footer is one line high with the
  overflow hidden. Each button of `footer_actions` has a short label below 768 px, its full
  label as `aria-label`, and the row scrolls when even those do not fit. A new button there
  needs both labels. The bulk edit footer shares the row's class (`tests/local/preview_layout_test.php`).
- **Interrupted applies resume via seed-stamped invisibility**: every
  recompute (counts, existing sets, the ignore-grouped exclusion) skips
  memberships stamped `component='local_groupdist' AND itemid = <this seed>`,
  so a retried adhoc run reproduces the original plan bit-identically, passes
  the fingerprint check and completes idempotently. Any new query feeding
  `distribution::build()` must apply the same exclusion or retries abort as
  "stale" with the remainder unwritten. The converse rule is that a seed
  whose run is spent is never reused for a NEW plan: `runlog::is_seed_spent()`
  (COMPLETED, PARTIAL, ABORTED with writes, or any stamped membership) makes `distribute.php` mint a
  fresh seed on Back and on preview, because under the old one the run's own
  stamped rows are invisible and a changed plan could place a user in a second
  group. `apply.php` refuses a POST under any spent seed (`is_seed_spent()`;
  `runlog::is_applied()` only picks the message), so an inline apply that
  committed some memberships cannot be retried with the same POST and the
  teacher starts a new distribution. `runlog::abort()` marks the memberships an earlier
  attempt wrote as written, and `apply_distribution::get_taskid_for_course()`
  ignores a task with no attempts left, so an exhausted task neither shows a
  frozen progress bar nor blocks a new apply. A seed also counts as spent when
  memberships stamped `local_groupdist` + the seed exist in the course, which
  covers a PENDING run that wrote (its `memberswritten` is 0 until sealed). The
  apply task never consults that check: its recompute must keep running under
  its own spent seed.
- **Candidate query**: `groups_get_potential_members()` is unusable here — it
  dies with `dml_exception('mixedtypesqlparam')` when asked for custom profile
  fields (MDL-70456). The own query uses
  `get_enrolled_join()` (which owns the SITEID front-page case — never inline
  the enrolment predicate), role assignments include parent contexts, and
  `onlyactive` is forced ON when the acting user lacks
  `moodle/course:viewsuspendedusers` (autogroup.php:100 parity).
  Every per-user lookup after the base query (profile, cohort, group and grade
  columns, the future-start marker) goes through `candidates::by_user_chunks()`,
  1000 ids per IN list: a large course exceeds PostgreSQL's 65535 placeholders
  in one statement. A new per-user lookup uses it too.
- **Custom fields**: always read via `fields::` bulk helpers (direct
  `{customfield_data}` by fieldid+instanceid); the handler's
  `get_instances_data(..., returnall: false)` is an N+1 trap (one
  `get_record('groups')` per group). Provisioning is lock-serialised
  (customfield tables have no unique indexes) and re-reads through
  `\core_customfield\api` (uncached), not the memoising handler.
  `ensure_fields_exist()` self-heals (an admin who deletes the fields or their
  category gets them back on the next `distribute.php` or `bulkedit.php`), and
  it writes the names under `force_current_language($CFG->lang)`, restored in
  `finally`: the names are site-wide, so the teacher whose request re-creates
  them must not decide their language. Seats value
  reads use `get_value()`/raw `decvalue` — `export_value()` returns the
  `displaywhenzero` text for 0. `group_handler::create()` is safe on both
  branches, but its `reset_caches()` moved between 5.1 and 5.2 — don't call it.
- **Applier**: every write goes through `groups_add_member($group, $userobj,
  'local_groupdist', $seed)` — bypassing it skips events/hooks/cache
  invalidations core relies on; passing the user OBJECT (candidates select
  `u.deleted`) skips a per-member `get_record`. A `dml_write_exception` inside
  a transaction poisons it on PostgreSQL: the chunk catch rolls back and
  replays member-by-member WITHOUT a transaction. `groups_add_member` returns
  true for already-members (idempotent re-runs). In the replay, a caught
  `dml_write_exception` is ambiguous (duplicate key vs deadlock/lock timeout —
  same exception type): re-check before counting it as added, and re-check
  with a **direct `$DB->record_exists('groups_members', ...)`**, never
  `groups_is_member()`. That helper is visibility-filtered — it short-circuits
  to `record_exists()` only when `visibility::can_view_all_groups()` is true,
  and otherwise admits another participant's row only for an ALL-visibility
  group (or MEMBERS with the viewer a member) — so on an OWN or NONE group it
  denies a row that exists and a successful write is audited as a failure.
  The two blindnesses compound: core's `groups_add_member()` guards its insert
  with the same helper, so it is also what raises the duplicate key that
  enters the replay. A write-side integrity check asks the table; visibility
  filtering is right on the DISPLAY side only, where dropping it would leak
  membership of hidden groups. Pinned by
  `applier_test::test_apply_counts_existing_membership_in_hidden_group`.
- **Affinity source visibility mirrors core** (`profile_field_base::is_visible`,
  listing case): ALL → everyone; TEACHERS → `moodle/site:viewuseridentity` at
  the course; PRIVATE/NONE → `moodle/user:viewalldetails` (NOT
  viewhiddendetails — teachers hold that by default and it would leak hidden
  fields). Cohort rule sources (`cohort_<id>`, binary '1'/empty membership
  column) and raw `cohortid` inputs on the WS/apply are both validated with
  `cohort_get_cohort($id, $context)` so hidden cohorts cannot be used as a
  membership oracle — `profilefields::is_allowed()` owns the dispatch.
  **Never enumerate cohorts as RULE SOURCES** (platforms carry thousands):
  `profilefields::get_fields()` lists fields only; the builder shows a cohort
  menu up to `options_form::COHORT_MENU_LIMIT` and switches to the
  `local_groupdist_search_cohorts` WS beyond it, and per-rule authorization
  is always the O(1) `cohort_get_cohort()` check.
- **A course group is the third rule source (`group_<id>`), and the
  never-enumerate rule does NOT extend to it.** That rule is about cohorts
  being site-level and numbering in the thousands; groups are course-bounded
  and `distribute.php` already resolves every destination group of the course
  to validate the selection. `profilefields::get_source_groups()` is both the
  picker's offer set and `is_allowed()`'s validator — one helper, so the two
  can never drift — bounded at `options_form::GROUP_MENU_LIMIT` (25, the
  preview's own `GROUP_CAP`) with `local_groupdist_search_groups` beyond it,
  for usability rather than disclosure. Authorization is
  `groups_get_all_groups()` with **all four visibility arms stated in the
  plugin** — ALL to anyone, MEMBERS to a member, OWN and NONE only to a
  `viewhiddengroups` holder — because being in that helper's result is not
  permission to read the group's MEMBERSHIP, which is exactly what a source
  exposes. Never reach for `groups_get_group()` (no course check, no
  visibility check — a cross-course membership oracle) or
  `groups_group_visible()` (that is the activity groupmode, a different axis
  from the `visibility` column).
- **Do NOT delegate that filtering to `groups_get_all_groups()`: it fails open
  on a cold cache.** `core_group\visibility::course_has_hidden_groups()` (which
  `can_view_all_groups()` calls) warms the `core/coursehiddengroups` entry,
  re-reads it and then **discards the value**, so a missing entry evaluates `false > 0` and reports "no hidden groups";
  `groups_get_all_groups()` then takes an unfiltered MUC shortcut and returns
  every group of the course. Byte-identical on 405/501/502/503-dev, and
  measured on m501: with that definition purged, one call returns the
  NONE-visibility groups. The window is one call wide per course after each
  purge — and `purge_all_caches()` runs on every plugin install and upgrade.
  Core's own group/index.php escapes it only because it passes `$withmembers`,
  which skips the shortcut. Pinned by
  `profilefields_test::test_group_source_visibility_holds_on_a_cold_cache`,
  which purges the definition first: `create_group()` warms it, and the warm
  path hides the bug. **Destinations follow the same rule:**
  `distribution::get_destination_groups()` reads `{groups}` directly (ALL to
  anyone, MEMBERS to a member, everything to a `viewhiddengroups` holder, and
  OWN to nobody else, because the preview lists a destination's existing
  members and core shows a member of an OWN group only their own row);
  `distribute.php`, `apply.php`, `get_preview`, `build()`, `bulkedit.php`,
  `save_group_fields` and the settings modal (`group_settings_form`) all
  resolve groups through it. The modal checks the group before the capability
  and refuses a missing id, a group of a course the caller may not enter and an
  unlisted group with the same `require_login_exception`, so it is no oracle of
  which group ids exist.
- **A group source reads what the run writes, so it carries two extra
  obligations.** The group value column applies the seed-stamped invisibility
  clause like the other three sites, or a resumed adhoc apply reads different
  values and aborts as stale. And a DESTINATION group used as its own source is
  vacuous whatever `ignoregrouped` says: with the filter on the candidate query
  removes everyone who could carry the value, and with it off the allocator keeps
  those members where they are (next entry). So the builder always disables those
  options and `options_form::validation()` backstops with `errorruleselfreference`.
- **With `ignoregrouped` off, a candidate already in a selected group stays put
  and still binds the others** (owner's decision, 2026-10-02).
  `allocator::keep_existing()` takes such users out of the placement before any
  path runs: nothing is written for them (runlog `WRITE_SKIPPED`), they are never
  unassigned and take no capacity, since the group's current count already holds
  them. Their rule values still count: an apart value they hold is held by each
  of their groups, and a together cluster with their composite value prefers
  their group, at the priority of the highest together rule (an apart rule above
  it outranks the pull, one below it yields). Right after the pull, and before
  any lower rule, comes whether the group takes the whole cluster. Members who are not candidates (the
  role or cohort filter left them out) are not considered. Until then the option
  meant "may be added to further groups", and the cluster and single paths
  disagreed about a member already in the chosen group.
- **`ruleset::is_membership_source()` is the test every display path owes.**
  Cohort and group values are both a bare `'1'`, so `get_preview`'s
  `build_value_maps()` and `auditreader`'s per-rule `membership` flag must
  substitute the rule label; keying either on `source_cohortid()` alone ships
  green and renders a literal `1` everywhere. **Groupings are not a source;
  the literal `group_` prefix is what keeps `grouping_7` from becoming group 7** — a
  grouping's value is keyed AND set-valued while the allocator holds one
  scalar per (rule, participant); the open modelling question is recorded in
  `docs/mockups/rule-source-groups.html`.
- **The member filter's cohort select is the deliberate exception to that
  rule — do not "fix" it to match.** `options_form::definition()` fetches it
  unbounded (`COHORT_WITH_ENROLLED_MEMBERS_ONLY`, limit 0), which is
  argument-for-argument core's own call in `group/autogroup_form.php`, reached
  from the same group management page. The two calls select different sets:
  the rule builder's is `COHORT_ALL`, while this one's `HAVING` admits only
  cohorts overlapping the course's enrolment list. Capping it was measured and
  rejected — core puts the grouping in a derived table and orders the outer
  query, so a `LIMIT` never reaches the aggregate and buys no query time while
  hiding valid choices. Facts the block comment at the call no longer carries: a `LIMIT 11`
  was measured and saved nothing, a members-filtered search would pay the same
  aggregate on every keystroke instead of once per render, the aggregate is
  core's to fix upstream (`autogroup_form` would benefit too), and the bound
  fails first on the front page (`get_enrolled_join()` skips the enrolment join
  at `SITEID`). Core's enrolled-members roster is also looser than this
  plugin's candidate set (it counts suspended users, disabled instances and
  expired or future enrolments), so a cohort whose only overlap is a suspended
  enrolment is offered and yields nothing. And
  `options_form_test::test_the_member_filter_is_bounded_by_the_roster` goes
  red if the mode is widened. `validation()` gates a submitted `cohortid` on
  `cohort_get_cohort()` as well, so all four entry points (form, `apply.php`,
  `get_preview`, `preview_page`) state the same check rather than leaning on
  QuickForm dropping unknown option values.
- **Keep apart and balance are both "spread" rules over one count.** The
  allocator's per-group `values` map holds how many holders of each
  (rule, value) a group has: keep apart reads it as held or not, balance as the
  count, and only keep apart records violations (`apartinfeasible`). A balance
  rule never ejects a member from a together cluster. The ideal the preview and
  the audit's "Why here?" show is the value's holders over the number of
  destination groups, computed in `get_preview::build_balance_stats()` and
  `auditreader::plan_explanations()`; change both together, except in whom they
  count: the preview counts the candidates a group keeps
  (`kept_candidates()`, ignore-grouped off) for every rule, as the allocator does
  (a keep-apart card counts only the repeats the run adds), and the log
  counts the members the run allocated alone (owner's decision, 2026100535). The balance line
  needs the whole run's rows, so it forces the audit's full peer scan like a
  keep-apart rule does.
- **A grade source (`grade_<itemid>`) is the third spread kind, numeric, and
  never touches the `values` map.** Its rule contributes `[graded count, grade
  sum]` per group to the placement vector, from the `graded`/`sums` state, in
  integers (grade × `NUMERIC_SCALE`); a participant without a grade contributes
  `[0, 0]` everywhere and is ordered last. It records no violations and never
  appears in `values`, so a code path that loops the spread rules and reads
  `values` must skip it. Equal sums are equal averages only at equal graded
  counts, so `allocator::improve_grade()` runs a swap pass per grade rule
  after placement: it exchanges two participants placed one by one (never a
  kept member, never one with a together value) whose values on every OTHER
  rule are identical, which is what keeps every other rule's counts, the
  group sizes and the capacity provably unchanged; a graded member goes for
  an ungraded one only from the group with exactly one graded member more
  (otherwise gathering the graded members would "improve" the spread). All
  of its arithmetic is integer, so preview and apply take the same swaps; a
  new input to it is an allocator input and needs the fingerprint like any
  other. Balance is its only mode (`ruleset::from_array()`
  refuses the others), and `profilefields::can_read_grades()`
  (`grade:viewall` AND `grade:viewhidden`, and `site:accessallgroups` when the
  course's own group mode is SEPARATEGROUPS, as core's grader report scopes
  its readers) is its only authorisation: the log's
  masking reads that alone, because a deleted item must still show the recorded
  grades to a reader who may see grades. The averages live in
  `get_preview::build_grade_stats()` and `auditreader::collect_peers()`; change
  both together, with the same difference in whom they count.
- **A suited rule compares a participant with a group, not with the others** (owner's decisions P16 to
  P20, 2026-12-25; the study is `moodle-dev/docs/designs/groupdist-proximity.md`, section 8). It is one
  of the two rules with parameters (`ruleset::SUITED_KEYS`, envelope version 2; version 1 is still read), the one
  mode a source may repeat in, and with `must` the only constraint besides capacity that refuses a group.
  - `ruleset::needs()` is the only reading of its condition: the allocator, the supply count, the preview's
    verdict and the log all ask it. Free text matches without case or accents, and a value stored as a
    JSON object matches by any of its parts, so a state-and-city field works with no knowledge of its type.
  - The group side is a check box or number group custom field (`features`). **Empty or zero is none**,
    unlike Seats, where empty is no limit. A number is a supply: `distribution::group_features()` takes out
    what **every** current member uses (candidate or not, by the union of the rules that draw on it), except
    this run's own stamped rows, and puts `left` in the fingerprint; the allocator takes one place per
    person and field, however many rules send them there (`count_unserved()`, `assign_many()`).
  - `must` makes the order of placement matter: `order_by_choice()` puts the clusters and participants who
    must have something before all others, fewest suited groups first. A cluster no group can take because
    of a `must` lets those members go one by one.
  - The feature is authorised like the source: `access::may_use_rule()` asks `features::get_offered()`,
    which is empty without core's right to view the groups' custom fields. The log masks the whole rule for
    a reader without it.
  - The log reads recorded facts only: `answerlabel` and `featurelabel` in the rule, `features` and
    `suited` (needed, unsuited) per group in `groupsjson`. Who of several got the last place is not
    recorded, so a group that served some says "had 2 left for 3".
  - `fields::create_chosen_features()` runs when its setting is saved and never self-heals, unlike Seats
    and Location: a feature field the administrator deletes stays deleted.
  - `rules.js` redraws no row for a change on the second line: the menus keep their own choice, and the
    typed answer its caret. A half-filled suited row **is** posted, so that validation can name it.
- **A nearest rule needs three plugins that this one never requires** (contract: `moodle-dev/docs/designs/`
  `groupdist-proximity.md` 7.4 and `local-address.md`). Only `proximity` names them, as strings; without them the
  mode is not offered, not accepted and not mentioned in a course.
  - **An address is no value.** `candidates` skips the rule's lookup, so `affinityN` is null and the preview,
    and the fingerprint's user part hold nothing of it. The allocator gets whole metres
    (`$distances`, `[rule][user][group]`), which are hashed into the fingerprint. New code that wants a
    distance per person is a privacy decision.
  - **`nearestrecord` is the only format of a person's distance**, written by `runlog::create()` in the place of the
    rule's value in `valuesjson`, so that every erasure, export, backup and restore already covers it: whole
    kilometres to their group and to the nearest one, and the nearer groups by their **position in `groupsjson`**
    (a restore renumbers ids; `auditreader::$positions` is built before any entry is dropped). `row_values()` reads
    it as '' on purpose. `distribution::$measures` is private: the preview must not reach it.
  - `nearesttext::why()` words it for two readers: EXACT gets kilometres, where from and why not measured; CELL
    gets the order of the groups, and one line for everybody who was not measured, whatever the reason. So
    `auditreader::get_warnings()` adds the two reasons up for CELL: apart, they would name the reason of that line.
  - Who may use the source is `proximity::get_precision()`: EXACT for a reader of the field, CELL for a holder of
    `local/address:usedistance`, whose homes go through `location::snap()` **before** any distance is taken.
    Rounding a number shown would not do: moving a group and reading again finds the home. `may_rule_on()`
    refuses an address for every other mode; `is_allowed()` still accepts it for recorded runs.
  - The cost is the square of the distance in steps of the tolerance, in integers. `improve_nearest()` moves only who
    holds nothing on any other rule and exchanges only those alike on all of them, so it breaks no other rule;
    a cluster is weighed whole, not by the part a group takes. A grade rule's pass counts the distances as one of the
    values two people must share. `COST_UNKNOWN` must stay above the square of the farthest distance in steps of
    100 metres (4 x 10^10).
  - `fields::ensure_fields_exist()` provisions *Address* only while its type is installed **and enabled**.
  - **No figure of the preview is the distance of one or two people** (`nearesttext::MIN_MEASURED`): `average()`,
    `longest()` and `verdict()` are the only code that turns the allocation's metres into text, for every reader. A figure added to
    the preview is checked against the ones beside it: the difference of two is a figure too.
  - `address_ws` counts who a run would *place*: members of the destination groups are left out whatever the form says,
    since a run never measures them. It never tells apart who removed their location.
  - In `rules.js` the address field sets the mode (`fitMode()`), an arrival box that is hidden is posted empty, and the
    coverage is asked again only when its question changes (`coveragekey`), not on a redraw.
  - The tests of the rule with the plugins share `tests/fixtures/address_course.php` and skip without them; the
    arithmetic is held without them by `allocator_nearest_test`, `nearesttext_test`, `nearestrecord_test` and
    `proximity_test` (`tests/fixtures/fake_address_api.php` through `proximity::replace_library()`).
- **One rule for "may this user preview or apply these options"**:
  `local/access.php`. `refused_option()` (rules through `may_use_rule()`, the
  role against `get_roles()`, the cohort through `cohort_get_cohort()`) is what
  `get_preview`, `apply.php` and the task ask; `options_form::validation()`
  asks its parts per element. `get_roles()` is core's autogroup menu (profile
  roles ∩ viewable roles), also the menu `distribute.php` builds. The adhoc
  task asks `may_apply()` again when it runs (capability included, as `$USER`,
  which cron sets to the queuing teacher), after checking the course still
  exists; every refusal aborts the run and returns without throwing.
- **One course lock covers an apply's decision and its write**
  (`access::get_apply_lock()`, `local_groupdist` / `apply_<courseid>`).
  `apply.php` holds it from `get_taskid_for_course()` and `is_seed_spent()`
  through the fingerprint check and `runlog::create()` to the inline write or
  the `queue_adhoc_task()` call, and redirects only after releasing it
  (`redirect()` exits, and `finally` does not run on exit); not acquired, it
  sends the teacher to the status page. The task holds it around build,
  fingerprint and write; not acquired, it calls `set_soft_retry_delay()`,
  which core does not count as a failure (it does spend one of the attempts).
  Tests stage contention with `tests/fixtures/refusing_lock_factory.php`
  through `$CFG->lock_factory`.
- **"Prevent last small group" is deliberately absent** — core disables it in
  fixed-group-count mode and this allocator balances within one member.
- **WS return structure is an allowlist**: preview data is rendered client-side
  only, from `get_preview` — a field added to the payload must be added to
  `execute_returns()` or `clean_returnvalue` silently strips it.
- **The settings modal is full core parity** — every element of
  `group/group_form.php`, including the enrolment key, visibility,
  participation and the picture. Why a file upload and the YUI picker work at
  all inside a `dynamic_form` is fleet-general and lives in `~/dev/CLAUDE.md`
  ("Modal forms"). What is specific here:
  - `groups_update_group($data, $this)` takes **two** arguments. `$editform`
    is what writes the picture; a third (`$editoroptions`) would re-run the
    `file_postupdate_standard_editor()` this form already did. It also calls
    `instance_form_save()` itself, so the form must not.
  - `definition_after_data()` cannot be copied from core verbatim: core reads
    `getElementValue('id')` and this form's hidden transport is `groupid`, so
    a copy silently finds no group, drops the picture rows and never freezes
    anything.
  - Visibility and participation freeze once the group has members. That is
    core's invariant, which `core_group_update_groups` enforces with
    `'The visibility of this group cannot be changed as it currently has
    members.'`; the freeze is display only (next bullet). Since this modal is
    reached from a bulk distribution flow, most groups here have members.
  - **Freezing is not a guard.** A frozen element (`_persistantFreeze`) still
    exports what was posted, and a select exports a value outside its options as
    nothing, the same as a value not posted. So `membership_values()` reads the
    three settings from the raw post, `validation()` and
    `process_dynamic_submission()` both ask
    `group_rules::membership_settings_errors()` (the save again under the
    members of that moment), and `definition_after_data()` sets the stored
    values before freezing (audit round 4, F-12/F-13).
- **Two deliberate divergences from core's group form, both safety.** The
  picture upload is validated: core accepts any file and lets
  `process_new_icon()` fail, and that failure path **deletes the group's
  existing picture**. Closing it takes both halves of `PICTURE_TYPES` +
  `validate_picture()`, and the traps are worth remembering — core's
  `web_image` group carries `svg`, `svgz` and `webp` (and `optimised_image`
  carries `webp`), none of which GD writes in `process_new_icon()`, so naming
  a group instead of the extensions advertises three formats that destroy the
  picture; and `MoodleQuickForm_filepicker::validateSubmitValue()` compares
  extensions only, so a renamed file still reaches the deletion path — hence
  the `get_imageinfo()` check. And the enrolment key is capped at 50
  characters, the real `{groups}.enrolmentkey` width, re-checked server-side —
  core's form says `maxlength="254"` and the modal is a web service endpoint,
  so the DOM cap means nothing.
- **The current picture is rendered from a template, not
  `print_group_picture()`.** That helper still wraps the image in a link to
  the participants list for anyone holding `moodle/site:accessallgroups` even
  when passed `$link = false`, and following it from inside the modal
  discards the unsaved form.
- **Bulk edit has no cancel, on purpose.** Saving writes through the web
  service as it goes, so a cancel in the footer would undo nothing — the
  control is "Back to groups", and `bulkedit.js` confirms before leaving
  while cells are still dirty. The sticky footer carries action buttons
  only; the unsaved-changes counter is page status and lives in the toolbar.
- **`bootstrap_compat_test` is the only gate that reads a class name.**
  Badge backgrounds must state the exact text utility the test's map names
  (BS5 defaults `.badge` to white, so `bg-light` alone renders ~1.05:1, and
  `bg-light` with the theme-relative `text-muted` is unreadable in dark mode;
  `text-warning` on text is refused, use `text-warning-emphasis`), no Bootstrap 4 spelling may
  survive, and `--mds-*` is core's namespace. Colours come from theme tokens
  with a fallback chain, never a literal: 5.1 and 5.2 ship dark mode, and a
  hardcoded accent that passes on white can fail on `--bs-body-bg` #1d2125.
- **The bulk edit columns preference is one grammar, written in two places.**
  `local_groupdist_bulkedit_columns` holds `<shown>;<known>`: `default` or the
  shown keys (core keys, custom fields as `cf<id>`, never the shortname, so a
  value fits 1333 characters and a key is safe in a CSS selector), then the ids
  of the custom fields the user has seen, or `*` when that list would not fit.
  `bulkedit_columns::encode()` and `encodeChoice()` in `bulkedit.js` must agree,
  and `clean_preference()` is the identity on both: core's REST route refuses
  (HTTP 400) any write whose cleaned value differs. Keys are matched against the
  live catalogue on every read, so a forged or stale key shows nothing; a field
  absent from `known` is "new" and shown. A row is re-rendered after the
  settings modal through `bulkedit_rows` (and its `bulkedit_corecell` partial),
  the template every page of the table is drawn with, so a row looks the same
  either way. The column widths are a second preference with the same contract,
  `local_groupdist_bulkedit_widths` (`key:px,...` or empty): its
  `clean_preference()` checks the grammar and the global bounds (80..800, each
  key once), `read()` keeps only the live catalogue's keys and raises a width to its
  column's own minimum, and `setWidth()`/`encodeWidths()` in `bulkedit.js` write
  only values the callback keeps. A custom field's `type` sizes its column but is
  stripped from the cells, whose keys the rows web service returns as an allowlist.
- **A group's own fields have one rule set, `group_rules`, for both doors.**
  The inline save and the settings modal ask it; neither carries a copy.
  `groups_update_group()` checks only the ID number, so a caller that skips the
  rules writes what it is given. Traps it closes: the record must carry
  `enablemessaging` (the current state when the save does not set it), or
  `groups_update_group()` turns the conversation off; the visibility and
  participation lock reads `{groups_members}` when the save runs, never the
  count the page drew, and refuses a *change* only, so a locked group's stored
  value round-trips; uniqueness is checked one group at a time against fresh
  rows, and a holder whose own rename is still waiting in the same call gets
  `errornamepending`/`erroridnumberpending` (a group leaves that set once
  reached, unless refused for waiting on another, so both sides of a swap say
  so). The enrolment keys and password-type text fields (the catalogue's
  `secret` columns) reach the page only while their column is named in the
  shown set (`keysloaded`, a password cell's `withheld`, closed on `[]`); a
  password field is no default column and does not arrive shown when new;
  showing a secret column stores the choice, then reads the rows again
  (`secretkeys`/`loadedkeys` on the shell). Core builds the key policy message as HTML; `group_rules` returns it as
  plain text, because the table writes messages with `textContent`.
  The save's field vocabulary prefixes every cell (`core_name`, `cf_name`), so a
  custom field whose shortname is a group column cannot be taken for it.
- **The bulk edit table is a client model over one row builder.** The page is a
  shell; `bulkedit.js` loads each scope once through `get_bulkedit_rows` and
  draws a page at a time through `bulkedit_rows.mustache` (the rows sit in a
  table of their own so the template lints alone). Groups come only from
  `bulkedit_page::scope_groups()` (destination groups, posted ids intersected),
  and whether the keys travel is decided by the STORED preference
  (`bulkedit_columns::read()`), never by a posted flag. The search, filters,
  sort and paging run over the model and read SAVED values, so an edited row
  keeps its place; unsaved edits and refusals live in the model (`dirty`,
  `errors`, keyed `groupid:field`) and are drawn again on every render; a save
  reloads the rows it wrote, then applies the view. The returns are an allowlist:
  `get_bulkedit_rows_test` compares the payload's keys with the builder's,
  so a key added to `build_row()` needs `cell_structure()` or the returns too.
  Server and client sort in natural order (`core_collator::SORT_NATURAL`,
  `Intl.Collator` with `numeric`).
- **The bulk edit selection belongs to the page on screen, and "Set a value…"
  only stages.** `render()` empties `state.picked` whenever `viewKey()` (scope,
  search, filters, sort, page, page size) changes, and trims it to the ids it
  draws on every render, so a save or a column change keeps the selection of
  the same page and an action never reaches a row out of sight (D131). The
  dialog's commit walks `state.picked` through `planStage()` and writes only
  the model's `dirty` set (`stageValue()`), exactly as an inline edit; the save
  is what reaches the server, where `save_group_fields` and `group_rules` judge
  every cell again. A row whose cell is not an editor as the table draws it
  (`stageTarget()`: locked, turned off by the visibility, read-only, absent) is
  skipped and counted. The dialog's value editor is the cells' own partial
  (`bulkedit_corecell`, `bulkedit_fieldeditor`) drawn from a model cell, and the
  fields it offers are the shell's `bulkfields`, the catalogue's editable
  columns, so neither can drift from the table. The dialog is core's modal
  markup inside the page, not `core/modal`: a press outside must close it only
  while it holds no choice. The dock's `bottom` adds core's sticky footer's
  height, measured into `--lgd-footer-h`.
- **The bulk edit bar is a generated copy of `local_dimensionskit`** (`js/esm/src/dimensionskit/`,
  `classes/local/dimensionskit/`, the `kit_*` strings and the marked block that ends `styles.css`), written by
  `mdl kit sync` and never edited here: what it lacks is changed in the kit (`dimensionskit_copy_test`).
  - `bulkedit_page::bar()` writes its data once, in `data-bar`; `bulkedit_bar.js` fetches the bundle and mounts it,
    and `bulkedit.js` tells it what changed (`drawBar()`, `drawSearch()`, `drawColumnMenu()`) and answers
    `BAR_CALLBACKS`. The bar keeps no state: a press it is not told of springs back, so `applyView()` tells it before
    the rows are drawn, and the search field in the same tick as the key.
  - The filters' rule is one, `keeps()` in `js/esm/src/bulkeditbar.ts`, asked by the table and by the counts
    (`counted()`), and tested by Jest. A new facet is a case of `valuesOf()` there and an entry of `facets()` in PHP.
  - Under 720 px `styles.css` draws the rows as cards with every field, so `drawColumnMenu()` takes the columns off the bar.
  - The bundle arrives on its own. Until it does nothing can be filtered, and one that never does hides the bar and
    leaves the table whole. A scope without rows gives the facets no counts, which is not zero.
  - `js/esm/bundle.json` makes `mdl grunt` build one self-contained `bundle.js`; `swizzle.json` keeps every component
    `prohibited`, and grunt writes a new one as `risky`.
- **The lock popover has two callers and one home.** `openLockPopover()` serves the table's lock and
  the settings modal's (`local_groupdist/form_lock`, added after each frozen setting by
  `group_settings_form::add_lock_buttons()`, once however often the late definition runs); the modal's
  lock carries the facts the table reads from its row (`lockFacts()`). While open from the modal the
  popover moves into the modal's root (D181: core's dialog sits above z 1040, and its focus lock
  traps there); `closeLockPopover()` always puts it back into the page, and the modal's root closes
  it on Escape (capture) and on `ModalEvents.hidden`, since ModalForm destroys the root on hide. The
  popover's own Escape stops propagation, or core's modal would close with it. The tokens are
  declared on `.local-groupdist-pop` and `.local-groupdist-formlock` as well as the page root.
- **Bulk edit saves are payload-bounded by design**: only dirty cells travel,
  the client slices sequential chunks of 100 and `save_group_fields` rejects
  calls above `MAX_CHANGES` (200). Partial cell saves are safe because
  customfield data controllers early-return on absent `customfield_<shortname>`
  properties (`data_controller::instance_form_save`, property_exists check) —
  never "helpfully" fill in the other fields' properties, that would wipe them.
  Each cell is validated like core's group form (parse, required, number
  ceiling, then the field's own `instance_form_validation()`), one group at a
  time; a refused cell goes into `errors` and is not written while the valid
  cells of the same call are saved, and only malformed requests (foreign or
  hidden group, non-editable field, too many changes) throw. Seats are whole
  numbers (the distribution reads them as `(int)`) in the inline save and the
  modal, and the non-negative rule is seats-only; other number fields use their
  own configured minimum. A provider-backed number field is read-only, because
  core's number validation skips fields with a provider and the web service
  would overwrite a computed value. A password-type text field stays
  inline-editable but is drawn as `type="password"` with
  `autocomplete="new-password"` (owner's decision, 2026-12): the stored value is
  still in the DOM, as in core's own group form, and `moodle/course:managegroups`
  plus the destination-group rule gate the page, the web service and the modal;
  the input type only keeps it off screen and out of the browser's autofill, and
  the value travels only while its column is shown (informative note 1).
- **The audit report reads the snapshot through windows, and every number in
  it is still a fact about the whole run.** `auditreader` pages group sections
  and participants; the "why here?" lines are built for the displayed window
  only, but the counts and peer lists behind them come from an exhaustive
  pass, never from the window (a page-local count would read as correct and
  be wrong). The peer pass keeps at most `PEER_CAP + 1` rows per
  (rule, value, group) bucket — that cap is what removed the quadratic walk
  the unpaged reader had, and `+ 1` is load-bearing: a member's own row sits
  in its own bucket and is removed before the list is sliced, which is also
  the only thing keeping a participant out of their own "separated from"
  line in the no-group bucket. The scan runs the whole run only when a
  keep-apart rule is in play, in keyset chunks (neither DB driver streams a
  plain recordset). Searching participants is SQL over `{user}`; searching
  groups is PHP over the snapshot — `valuesjson` is never searched, because
  `json_encode` escaping (`/` → `\/`, non-ASCII → `\uXXXX`) makes a portable
  LIKE silently wrong.
- **The audit report's two member counts are different numbers on purpose.**
  `MEMBERS_PREVIEW` (5) is what a section card opens with, because sections lay
  out three to a row; `MEMBERS_PER_PAGE` (20) is a real window — what "show
  more" pulls and what the pinned single-group page pages by. Collapsing them
  back would either bloat the cards or make a fifty-member group ten clicks.
  The column count is capped by a percentage flex-basis with a 19rem floor, not
  by a grid or a media query: only a percentage basis caps the count, and only
  a container-driven rule survives the block drawer narrowing `#region-main`.
- **The "group since deleted" marker asks the table, never
  `groups_get_all_groups()`.** `auditreader::live_group_ids()` reads
  `{groups}` by courseid directly. The helper is visibility-filtered on the
  same rule as `groups_is_member()` (and fails open on a cold cache, above), so
  a live NONE-visibility group would read as deleted for every reader lacking
  `moodle/course:viewhiddengroups`. Existence is a fact about the course, not a
  display decision. **Display is a decision, and it is the reader's:** a
  destination group the reader may not see is left out of the sections, the
  searches, the counts and the peer lists (`hidden_group_ids()` +
  `hidden_where()`), by the more restrictive of the visibility
  `runlog::create()` records per group in `groupsjson` and the live `{groups}`
  row (the constants grow with what they hide, so `max()`); a recorded value
  outside core's four reads as NONE, and a group gone with no recorded
  visibility counts as NONE. With a hidden destination, `hidden_where()` also
  drops the WRITE_SKIPPED rows (kept where they were: already in a selected
  group, perhaps the hidden one), and `get_totals()` recounts planned
  memberships only (`groupid <> 0`), the meaning of the stored
  `memberstotal`; counting the no-group rows made a hidden reader's total
  differ from everyone else's. Pinned by
  `auditreader_test::test_hidden_group_is_left_out_and_not_reported_deleted`
  (a control deletes a visible group for real) and
  `test_hidden_destination_groups_are_left_out`.
- **Every door asks one of three rules, found from the tree.** Distributing
  (`distribute.php`, `status.php`, `apply.php`, `get_preview`, `search_groups`,
  `search_cohorts`, the button, the adhoc task through `may_apply()`):
  `access::may_distribute()` = `local/groupdist:distribute` + `enters()` +
  `group_scope_allows()` (accessallgroups under SEPARATEGROUPS, owner's decision
  of 2026100513). Editing groups (`bulkedit.php`, `save_group_fields`, the
  settings modal, the button): `access::may_manage_groups()` = managegroups +
  `enters()`, no group scope (core's group pages have none). `enters()` refuses
  the site course; compare ids with `(int) SITEID`, which is a string.
  `tests/local/every_door_test.php` globs the pages, web services, dynamic forms
  and tasks and fails on a bare `require_capability`/`has_capability` of the
  three capabilities outside `access.php`/`auditaccess.php`;
  `door_rules_test.php` enters each door as a suspended teacher with
  password-less guest access, and under SEPARATEGROUPS. A new door joins a
  rule, or the scanner reddens. Round 1 fixed only the doors its finding
  named; the siblings were round 2's N-01.
- **Every audit door asks `auditaccess`.** `audit.php`, `audit_ws::resolve_run()`
  (both audit web services), the course Reports link in `lib.php` and the log
  button on `status.php` call `require_read()`/`can_read()`; none asks
  `viewauditlog` alone. The rule is the capability, an active way in as staff
  (`is_viewing() || is_enrolled(..., true)`, never `can_access_course()`), and
  `moodle/site:accessallgroups` when the course's group mode is SEPARATEGROUPS
  (owner's decision for the audit round of 2026100512). A run is loaded by id
  AND courseid in one query, so a foreign run and a missing one read alike.
- **Rule masking in the log has three inputs**: the source's own read rule
  (`is_allowed()` / `can_read_grades()`), the `unresolved` flag a restore
  writes, and a password text field (`auditreader::is_password_field()`, read
  live: masked for every reader, administrators included). A masked group or
  cohort rule shows a generic label, and its warnings carry no counts or
  values. Stored warnings are read through `WARNING_TYPES` with numeric fields
  cast: restore brings `warningsjson` from any site.
- **A value in a run's warnings or rules goes with its last holder.** `runlog::pseudonymise_user()`
  and `pseudonymise_user_in_course()` call `erase_orphan_values()`: an
  APART or SPLIT value no active row of the run holds becomes `''` with
  `'erased' => true`, read through a sentence that names no value
  (`warningaparterased`, `warningspliterased`; owner's decision, 2026100513);
  the upgrade to 2026100513 ran it over every run with a pseudonymised row,
  the restore runs it over the runs it wrote (`after_execute_course()`, for
  participants the backup did not carry), and the privacy provider's
  userlist deletion pseudonymises with `$erase = false` and erases once. A
  row whose account is `deleted = 1` holds nothing, as in the reader, and the
  run is written only when a value was erased.
  A SPLIT value is the keep-together values joined with `' / '`, compared as
  a tuple: each part held apart does not keep it. The warning also stores
  `parts`, one `rule` and `value` each, so that both readers word them as their
  sources do; an erasure compares them and removes them with the value. A value
  is a person's free text: never split a joined text back into values, and key
  a combination through `allocator::join_values()`, which escapes its separator. A run logged before
  2026100535 has none and reads as its joined text.
  A suited rule's answer follows the same rule (owner's decision, 2026-12-25). It is stored
  **twice**, in `rulesjson` (`answer`, `answerlabel`) and in `optionsjson`, and goes from both in one
  write; the rule keeps the rest and reads as "answer removed from the log". `held`, recorded with the
  run, says whether a participant had it: "not SP" in a run with nobody of SP names no participant, so
  no deletion touches it. An erased answer is `''` and matches nobody (`ruleset::is_answer()`), an empty
  part of a composite value included. A new key of a rule or option that can hold a person's value
  joins `erase_orphan_values()`, whatever column it lands in. Two known limits: a queued apply carries
  the options in `{task_adhoc}` until it ends (a failed one until core's cleanup, four weeks by default),
  and two deletions of the same run that overlap can each write back what the other erased, warnings
  included, until another deletion reaches that run.
- **Restore brings the log only with users and logs**, as the backup side asks,
  and stores a recorded visibility outside core's four as NONE.
- **A membership the plugin stamped is restored by the plugin.** Core calls
  `local_groupdist_restore_group_member()` (`lib.php`) for each row of this component and
  takes a missing function, or null, as "restored", so the row is lost in silence: the
  function returns `groups_add_member()`'s own boolean. The item id is the seed and is kept,
  so the seed is spent in the copy even when the log did not travel.
- **Restore remaps what it can and marks the rest.** A group rule source is
  rewritten to the restored group, or marked `unresolved`; a grade rule is
  always unresolved (grade item ids are not mapped), profile and cohort rules
  are unresolved when the backup comes from another site. A group the restore
  left behind gets a negative stand-in id (`FIRST_UNMAPPED_GROUPID`, -2, -3,
  ...), never the source course's id, which may be a live group of another
  course here; 0 stays "no group".
- **The outcome badge is painted only when `outcome.notable`.** Every row of a
  healthy run says "written", so the reader learns nothing from it; the label
  still travels in the web service payload, and `audit_ws` declares `notable`
  in its returns — the structure is an allowlist, so a new key added to the
  builder and not to the returns is silently stripped.
- **Anything the audit report displays goes through `plaintext::format()`
  first.** Values land in a Mustache double stash and in `PARAM_TEXT` web
  service fields: the default escaping would be encoded twice on screen, and
  an unstripped `<` makes `clean_returnvalue()` throw, so the page renders
  and then dies on the first search keystroke. The helper also covers
  `formatstringstriptags = 0`, where `format_string()` keeps markup and returns
  `&amp;` for a bare ampersand, which the sinks would show literally.
- **Admin-set names come in two spellings here, and both are in use.** The
  general rule — which sinks need PLAIN, which need ESCAPED, and why an
  ampersand is the only fixture that reveals a mistake — is in `~/dev/CLAUDE.md`
  ("Escaping an admin-set name"). This plugin's map: everything takes the plain
  spelling through `plaintext::format()` (`bulkedit_page::plain()`,
  `fields::plain()`, `profilefields::plain()`, `auditreader::display_value()`,
  the `get_preview` payload and the search web services, `distribute.php`'s
  selected-group chips) EXCEPT two form sinks —
  `options_form`'s `cohortid` select and, via `fields::get_seats_label(true)`,
  its "use seats" label and no-seats note. `options_form` therefore holds both
  cases a few lines apart, and `options_form_test` pins both directions.
- **The audit log is a snapshot, never a reference**: `runlog` stores rule
  labels, per-user values and group names as they were at apply time; the
  audit UI derives explanations from these stored facts, never by replaying
  the engine. Deletion pseudonymises (userid 0, values blanked) instead of
  removing rows; course deletion purges via observer (the recycle bin keeps
  a backup file, not the course). Retention = `auditretentiondays` setting +
  daily `cleanup_audit` task. Because it is a snapshot, rows written before a
  formatting change keep the old spelling — a rule label escaped by the older
  code stays escaped, and no migration can undo it, since `format_string`'s
  escaping is not injective (an escaped "A & B" and a field genuinely named
  "A &amp; B" are the same bytes). `applier::apply()` requires the runid — the
  `distribution_applied` event carries it as objectid.
- **The privacy provider is a full provider**: the audit tables (metadata +
  export + pseudonymising deletes + userlist), the bulk edit columns
  preference `local_groupdist_bulkedit_columns` (declared in
  `lib.php:local_groupdist_user_preferences()` so the WS may set it), and the
  memberships the applier writes. Those are core rows stamped
  `component='local_groupdist'`, which core_group's provider skips (it handles
  the empty component only), so the provider links `core_group` and calls its
  helpers with the plugin's component, the `enrol_meta` pattern. The messages of
  those groups' conversations are core_group's to export only for the
  memberships it exports, so `export_user_data()` calls
  `core_message`'s `export_conversations()` for each stamped one, and the
  metadata links `core_message`. A new user
  preference means extending BOTH lib.php and the privacy provider; a new core
  write stamped with the component means a new subsystem link.
- **Native user columns are sources only where core shows them.** Department
  and institution are identity fields (`core_user\fields::get_identity_fields()`),
  city and country follow `hiddenuserfields` + `moodle/course:viewhiddenuserfields`.
  `profilefields::get_fields()` is the one gate: the form, `get_preview`,
  `apply.php` and the audit masking all reach it through `is_allowed()`.
- **What the builder offers is narrower than what `is_allowed()` accepts.**
  `get_offered_fields()` drops text area and date custom fields (their values
  do not group people), but the filter lives in the offer only: moving it into
  `get_fields()` would mask every recorded run that used such a field. A
  password text field (`param3 = 1`) is dropped from the offer AND refused in a
  new rule by `profilefields::may_rule_on()` (what the form, `get_preview`,
  `apply.php` and the task ask, through `access::refused_option()`), while
  `is_allowed()` keeps accepting it: the log masks a recorded password rule on
  its own, for every reader (`auditreader::is_password_field()`, read live). A
  checkbox field reads Yes/No from the `checkbox` flag `runlog` records in the
  rule snapshot, never from the field's current type.

## Testing notes

- `allocator_test` is pure `basic_testcase` — keep it DB-free.
- The page tests (`apply_page_test`, `distribute_page_test`, `status_page_test`,
  `bulkedit_script_test`) include the page script itself, which works because
  every page script loads `config.php` with `require_once` (a plain `require`
  re-runs a 4.5 root `config.php`; 5.x's `public/config.php` already uses
  `require_once`); verified on 5.1 and 5.2. The `formatstringstriptags = 0` tests use a bare `&` and
  a `<3` as fixtures, never tag-shaped input, which strips the same either way;
  a custom field name cannot hold a bare `<` (`core\persistent::get()` cleans it
  as `PARAM_TEXT`), so `fields_test` uses ampersands only.
- Provisioning tests must call `fields::reset_field_cache()` around
  `ensure_fields_exist()` (request-level static cache).
- Saving group field values in tests goes through
  `group_handler::create()->instance_form_save()` **as admin** — the handler
  silently drops fields the current user cannot edit.
- WS tests need `$_POST['sesskey'] = sesskey();` before
  `call_external_function()`. The same applies to building a `dynamic_form`
  with submitted `$ajaxformdata`: `_process_submission()` calls
  `confirm_sesskey()`, which reads the superglobal and never the payload.
- Submitting the settings modal in a test means submitting what the browser
  would. `customfield_number` pairs its input with a hidden
  `<name>_maximum` ceiling element and a `compare`/`lt` rule, so omitting it
  fails validation with a maximum-value error; and
  `customfield_text::instance_form_validation()` indexes `$data[$elementname]`
  unguarded, so omitting a text field raises a warning the `--fail-on-warning`
  gate turns into a failure. The enrolment key policy is **on by default**
  (`groupenrolmentkeypolicy`), so a test key must either be strong or the
  policy explicitly switched off.
- **PHPUnit metadata is PHP attributes, never doc-comments.** `#[CoversClass]`
  on the class, `#[DataProvider]` on the method, imported from
  `PHPUnit\Framework\Attributes\`. The fleet exception that keeps a
  class-level `@covers` docblock applies only while `$plugin->supported`
  includes 405, because moodle-cs on the 4.05 CI leg cannot see attributes —
  this plugin is `[501, 502]`, so it does not apply. PHPUnit 11.5.55 (vendored
  by 5.1/5.2) raises one test-runner deprecation per doc-comment annotation and
  PHPUnit 12 drops the form entirely; a clean run reports no deprecation line
  at all, so any reappearance is a regression.
- `bootstrap_compat_test` is `#[CoversNothing]` on purpose: it scans
  `templates/`, `amd/src/`, `classes/` and `styles.css` for class names, so
  there is no class under test. It carried `@covers auditreader` until the
  attribute conversion — a copy-paste artifact, not a claim about the reader.

## When in doubt

Follow the patterns in existing files. The codebase is internally
consistent — if a new file feels like it matches no existing shape,
re-examine the approach.
