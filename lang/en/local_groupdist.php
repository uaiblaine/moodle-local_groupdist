<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * English language strings.
 *
 * @package    local_groupdist
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['addrule'] = 'Add rule';
$string['affinityhelpnearest'] = '* **Nearest group**: each participant goes to the group nearest to an address of their profile, in a straight line. Whoever would lose most by missing it chooses first, and two people are exchanged when that shortens the trips. An address field offers only this strategy.';
$string['affinityhelpnearestwhen'] = '* A face-to-face meeting in several places of a city, with as many groups in each as it can hold: **Nearest group**, with the seats and the address of each group filled in.';
$string['affinitynone'] = 'Do not group (default)';
$string['affinitysection'] = 'Affinity';
$string['affinitysection_help'] = 'Rules that decide who goes to which group, each reading a profile field, a cohort, a course group or a grade item of the course. Each rule follows one of these strategies:

* **Keep together**: participants with the same value go to the same group, split only when the seats run out.
* **Keep apart**: participants with the same value go to different groups while there are groups enough; past that the value repeats and the preview warns.
* **Balance across groups**: each value is spread over the groups in proportion, so every group gets about the same number of its holders. With a grade item it keeps the groups\' average grades close to the course\'s overall average instead.
* **Suited group**: participants with a certain answer go to groups that have, or do not have, a certain field: a check box or a number of the groups. **Prefer** places everybody and warns; **Must** leaves without a group whoever finds no place.{$a->nearest}

When to use each one:

* Teams that must share a place, a shift or a language: **Keep together**.
* One mentor or one manager per group: **Keep apart**.
* A mix of cities or departments in every group, or a few participants who need accessibility support in each: **Balance across groups**.
* Groups of mixed level, by the grade of a test or the course total: **Balance across groups** with that grade item.
* Participants who drive, in the places with parking, and people from another state in the place meant for them: **Suited group**, *Prefer*.
* Participants who need step-free access: **Suited group**, *Must*.{$a->nearestwhen}

**Example**: 30 participants from Fortaleza and 8 groups, four of them already holding 4 members. **Keep apart** gives one to each group and then sends the rest to the emptiest groups, which end with 6 each against 1 or 2 in the others; **Balance across groups** gives 4 to six groups and 3 to the other two.

The order of the rules is their priority: when two disagree, the one higher up prevails. No rule ever exceeds a group\'s seats. In **Suited group** a number field is how many people the group serves, counting the members it already has. A grade item offers only **Balance across groups**, is listed only to those who may see every grade of the course, hidden ones included, and places participants without a grade last.';
$string['allocationsection'] = 'Allocation';
$string['appliedsummary'] = 'Distribution applied: {$a->added} memberships across {$a->groups} groups.';
$string['applyaborted'] = 'The background distribution stopped before finishing: enrolments or groups changed, or the plugin was updated, after the preview. Memberships written: {$a}. Preview and apply the distribution again.';
$string['applydistribution'] = 'Apply distribution';
$string['applyfinished'] = 'The distribution run has finished. Check the groups page for the result.';
$string['applyfootnote'] = 'Large runs are applied in the background and show a progress bar.';
$string['applymessagerefused'] = 'Participant distribution NOT applied';
$string['applymessagerefusedbody'] = 'The background run stopped without writing anything more: you may no longer apply this distribution in this course, or one of its rules, its role or its cohort is no longer available to you.';
$string['applymessagestale'] = 'Participant distribution NOT applied';
$string['applymessagestalebody'] = 'Enrolments or groups changed, or the plugin was updated, between your preview and the background run, so nothing was written. Please preview and apply the distribution again.';
$string['applymessagestalepartialbody'] = 'Enrolments or groups changed, or the plugin was updated, between your preview and the background run, so the run stopped. {$a} memberships written by an earlier, interrupted attempt of this run were kept, and the other participants were not placed. Please preview and apply the distribution again.';
$string['applymessagesuccess'] = 'Participant distribution applied';
$string['applymessagesuccessbody'] = 'The background distribution finished: {$a->added} memberships across {$a->groups} groups.';
$string['applyprogress'] = 'Writing group memberships';
$string['applyrunning'] = 'The distribution is being applied in the background. You can leave this page; memberships keep being written.';
$string['applyshort'] = 'Apply';
$string['applyunfinished'] = 'The latest distribution has not finished, and no background task is left to complete it. Some memberships may already have been written. Check the groups page, then start a new distribution from it to place the remaining participants.';
$string['auditallgroups'] = 'All groups of this run';
$string['auditby'] = 'Applied by';
$string['auditclearfilters'] = 'Clear filters';
$string['auditcountergroups'] = 'Showing {$a->shown} of {$a->total} groups · {$a->members} participants';
$string['auditcountergroupsrange'] = 'Showing {$a->from} to {$a->to} of {$a->total} groups · {$a->members} participants';
$string['auditcountermembers'] = 'Showing {$a->shown} of {$a->total} participants';
$string['auditcountermembersrange'] = 'Showing {$a->from} to {$a->to} of {$a->total} participants';
$string['auditgroupdeleted'] = 'group since deleted';
$string['auditlog'] = 'Distribution log';
$string['auditmaskedcohortlabel'] = 'A cohort hidden from you';
$string['auditmaskedgrouplabel'] = 'A group hidden from you';
$string['auditmaskedvalue'] = 'value hidden from you';
$string['auditmeta'] = 'seed {$a->seed} · plugin {$a->version} · {$a->written} of {$a->total} memberships written';
$string['auditnogroup'] = 'Without a group';
$string['auditnomatches'] = 'No group or participant of this run matches the current search.';
$string['auditnoruns'] = 'No distributions have been applied in this course yet.';
$string['auditoutcomefailed'] = 'failed';
$string['auditoutcomeplanned'] = 'planned';
$string['auditoutcomeskipped'] = 'no write needed';
$string['auditoutcomeunassigned'] = 'no seat';
$string['auditoutcomewritten'] = 'written';
$string['auditremoved'] = 'Deleted or anonymised user';
$string['auditrestored'] = 'Restored from backup';
$string['auditretentiondays'] = 'Audit log retention (days)';
$string['auditretentiondays_desc'] = 'Distribution audit runs older than this are deleted by a daily scheduled task. 0 keeps the log forever.';
$string['auditrules'] = 'Rules applied (labels as of apply time)';
$string['auditrun'] = 'Run of {$a}';
$string['auditsearchgroup'] = 'Search groups';
$string['auditsearchparticipant'] = 'Search participants';
$string['auditshowmoremembers'] = 'Show {$a} more';
$string['auditsnapshotnote'] = 'Snapshot: everything below shows the data as it was at apply time. Later changes to profiles, cohorts or groups do not alter this record.';
$string['auditstatus'] = 'Status';
$string['auditstatusaborted'] = 'Aborted';
$string['auditstatuscompleted'] = 'Completed';
$string['auditstatuspartial'] = 'Partial';
$string['auditstatuspending'] = 'Pending';
$string['auditwhen'] = 'When';
$string['auditwhy'] = 'Why here?';
$string['auditwhyapart'] = 'Rule {$a->index} · Keep apart · {$a->label}: separated from {$a->others}.';
$string['auditwhyapartsame'] = 'Rule {$a->index} · Keep apart · {$a->label}: shares the group with {$a->others}.';
$string['auditwhybalance'] = 'Rule {$a->index} · Balance across groups · {$a->label}: value "{$a->value}" — {$a->count} in this group, ideal {$a->ideal}.';
$string['auditwhybalancegrade'] = 'Rule {$a->index} · Balance across groups · {$a->label}: grade {$a->value} — group average {$a->average}, overall average {$a->overall}.';
$string['auditwhymasked'] = 'Rule {$a->index} · {$a->label}: value hidden from you.';
$string['auditwhynearest'] = 'Rule {$a->index} · Nearest group · {$a->label}: places by distance whoever could be measured. The log has no distance to show you for this participant.';
$string['auditwhynearestfirst'] = 'Rule {$a->index} · Nearest group · {$a->label}: this group is {$a->distance} {$a->from}, and no other is nearer.';
$string['auditwhynearestfirstcoarse'] = 'Rule {$a->index} · Nearest group · {$a->label}: no other group is nearer.';
$string['auditwhynearestnoarrival'] = 'Rule {$a->index} · Nearest group · {$a->label}: the address is far from every group and the rule has no located arrival point for it, so the distance did not count.';
$string['auditwhynearestnogroup'] = 'Rule {$a->index} · Nearest group · {$a->label}: this group has no located address, so it counts as the farthest.';
$string['auditwhynearestnowhere'] = 'Rule {$a->index} · Nearest group · {$a->label}: the address has no known location, so the distance did not count.';
$string['auditwhynearestplace'] = 'Rule {$a->index} · Nearest group · {$a->label}: this group is {$a->distance} {$a->from}, number {$a->place} in order of distance.';
$string['auditwhynearestplacecoarse'] = 'Rule {$a->index} · Nearest group · {$a->label}: this group is number {$a->place} in order of distance.';
$string['auditwhynone'] = 'No rule constrained this participant.';
$string['auditwhysuited'] = 'Rule {$a->index} ({$a->label}): goes to {$a->groups}, and this is one of them.';
$string['auditwhysuitedmust'] = 'Rule {$a->index} ({$a->label}): must go to {$a->groups}, and no group the rules allow had a place left.';
$string['auditwhysuitedpartly'] = 'Rule {$a->index} ({$a->label}): goes to {$a->groups}. This group had {$a->left} left for {$a->needed} participants of this run.';
$string['auditwhytogether'] = 'Rule {$a->index} · Keep together · {$a->label}: value "{$a->value}" — placed with {$a->count} more of the same value.';
$string['auditwhyunsuited'] = 'Rule {$a->index} ({$a->label}): should go to {$a->groups}, and is here for lack of a place there or because of a rule higher up.';
$string['auditwritten'] = 'Written';
$string['backadjust'] = 'Back and adjust';
$string['backadjustshort'] = 'Back';
$string['backtogroups'] = 'Back to groups';
$string['balanceaverage'] = 'Average';
$string['balancecounted'] = 'With a grade';
$string['balanceideal'] = 'ideal {$a}';
$string['balancemoregroups'] = '… and {$a} more groups';
$string['balancenovalue'] = 'No value';
$string['balanceoffcell'] = '(off the ideal by 2 or more)';
$string['balanceother'] = 'Other';
$string['balanceoverall'] = 'Overall';
$string['balancerange'] = 'Lowest–highest';
$string['balanceverdictaverages'] = 'Group averages within {$a} of the overall average';
$string['balanceverdictoff'] = 'Groups off the ideal by 2 or more: {$a}';
$string['balanceverdictwithin'] = 'Every group within {$a} of the ideal';
$string['barlabel'] = 'Group filters';
$string['barthing'] = 'group';
$string['barthings'] = 'groups';
$string['bulkeditfootnote'] = 'The description, the picture and the other settings open under "Edit".';
$string['bulkeditgroups'] = 'Bulk edit groups';
$string['cellname'] = '{$a->column}, {$a->group}';
$string['chosenoptions'] = 'Chosen options';
$string['cleanupfieldsonuninstall'] = 'Remove group fields on uninstall';
$string['cleanupfieldsonuninstall_desc'] = 'If enabled, uninstalling the plugin deletes the group custom fields it provisioned (seats capacity, location, the address where the site has that field type, and the group features) together with the values stored in them for every group. If disabled, the fields and their data are kept and can be managed under group custom fields.';
$string['clearselection'] = 'Clear selection';
$string['cohortsourcelabel'] = 'Cohort: {$a}';
$string['columncreated'] = 'Created';
$string['columndescription'] = 'Description';
$string['columnenrolmentkey'] = 'Enrolment key';
$string['columnfreeseats'] = 'Free seats';
$string['columngroup'] = 'Group';
$string['columngroupings'] = 'Groupings';
$string['columnheadingfields'] = 'Custom fields';
$string['columnheadinggroup'] = 'Group';
$string['columnidnumber'] = 'ID number';
$string['columnmembers'] = 'Members';
$string['columnmessaging'] = 'Group messaging';
$string['columnmodified'] = 'Last modified';
$string['columnname'] = 'Group name';
$string['columnnamehint'] = 'Edit in the first column';
$string['columnparticipation'] = 'Participation';
$string['columnpicture'] = 'Picture';
$string['columnreadonly'] = 'Read-only';
$string['columnsetaccess'] = 'Access';
$string['columnsetdistribution'] = 'Distribution';
$string['columnsetidentity'] = 'Identity';
$string['columnvisibility'] = 'Visibility';
$string['coverageapproximate'] = 'The distances will be approximate: you may measure from this field but not read it, so each home counts as the centre of an area of about 1 km.';
$string['coveragecity'] = '{$a} addresses tell only the city, which is not enough to measure.';
$string['coveragecityone'] = '1 address tells only the city, which is not enough to measure.';
$string['coverageexpired'] = '{$a} locations have expired.';
$string['coverageexpiredone'] = '1 location has expired.';
$string['coveragefailed'] = 'The addresses could not be counted now. The preview says how many participants were measured.';
$string['coveragenogroups'] = 'The groups need an address: none of the selected ones has a located one, so this rule has nothing to measure to.';
$string['coveragenone'] = '{$a} participants have no address that can be located.';
$string['coveragenoneone'] = '1 participant has no address that can be located.';
$string['coveragesummary'] = '{$a->located} of {$a->people} participants located, {$a->groupslocated} of {$a->groups} groups.';
$string['coveragewait'] = 'Checking the addresses…';
$string['distributeparticipants'] = 'Distribute participants';
$string['docklabel'] = 'Act on the selected groups';
$string['editgroupsettings'] = 'Group settings — {$a}';
$string['editunsavedquestion'] = '"{$a}" has unsaved changes. Save them before its settings open, so the form shows what the table holds.';
$string['editunsavedsave'] = 'Save and open';
$string['editunsavedtitle'] = 'Unsaved changes in this group';
$string['enrolmentkeyreload'] = 'Shown when the column is shown';
$string['enrolstartbadge'] = 'starts {$a}';
$string['erroralreadyapplied'] = 'This distribution has already been applied. To distribute participants again, start a new distribution from the groups page.';
$string['errorhiddenvisibility'] = 'Not available with this visibility: Moodle turns it off when the group\'s members cannot see who else is in it.';
$string['erroridnumberpending'] = 'This ID number still belongs to a group whose ID number changes in the same save. Save that group first, or give one of them a temporary ID number.';
$string['errorinvalidchoice'] = 'Choose one of the options offered.';
$string['errorlockedmembers'] = 'Locked: the group has members.';
$string['errornamepending'] = 'The name "{$a}" still belongs to a group renamed in the same save. Save that group first, or give one of them a temporary name.';
$string['errornearestarrival'] = 'Rule {$a->index}: the place in "{$a->box}" could not be located. Type the postcode of a street or coordinates, such as -23.561, -46.656, or leave the box empty.';
$string['errornearestfar'] = 'Rule {$a->index}: the distance past which people are measured from where they arrive must be a whole number of kilometres from 0 to {$a->limit}.';
$string['errornearesttolerance'] = 'Rule {$a->index}: the distance within which groups count as equally near must be a whole number of kilometres from 0 to {$a->limit}.';
$string['errornearesttwice'] = 'Rule {$a}: another rule already goes by distance, and a distribution takes one. Remove one of them.';
$string['errornogroups'] = 'Select at least one existing group to distribute participants into.';
$string['errornogroupsedit'] = 'Select at least one existing group to edit.';
$string['erroroverbookrange'] = 'Overbooking must be between 0 and 99.';
$string['errorpartlyapplied'] = 'Part of this distribution has already been applied, so it cannot be applied again. To place the remaining participants, start a new distribution from the groups page.';
$string['errorruleselfreference'] = 'Rule {$a->index} uses "{$a->group}", which is one of the groups this run distributes into. Its members already sit in it and nobody else holds its value, so the rule would have no effect. Choose another group.';
$string['errorseatswhole'] = 'You must enter a whole number here.';
$string['errorstale'] = 'Enrolments or groups changed, or the plugin was updated, since the preview, so nothing was applied. Please run the distribution again.';
$string['errorsuitedincomplete'] = 'Rule {$a} is incomplete: choose the answer and what the groups must have.';
$string['errortaskpending'] = 'A distribution is already being applied for this course. Wait for it to finish before starting another one.';
$string['event_distribution_applied'] = 'Distribution applied';
$string['event_locations_requested'] = 'Expired locations requested';
$string['facetcapacity'] = 'Capacity';
$string['facetchanges'] = 'Changes';
$string['facetempty'] = 'Empty';
$string['facetfree'] = 'Has free seats';
$string['facetfull'] = 'Full';
$string['facetnogrouping'] = 'No grouping';
$string['facetnomatch'] = 'Nothing matches the search.';
$string['facetnotset'] = 'Not set';
$string['facetover'] = 'Over capacity';
$string['facetrefused'] = 'Not saved';
$string['facetsearchgroupings'] = 'Search {$a} groupings';
$string['facetset'] = 'Set';
$string['facetunsaved'] = 'Unsaved';
$string['facetwithmembers'] = 'With members';
$string['facetwithoutpicture'] = 'Without picture';
$string['facetwithpicture'] = 'With picture';
$string['featurecomputers'] = 'Computers in the room';
$string['featuredropoff'] = 'Drop-off area';
$string['featurefields'] = 'Group features to create';
$string['featurefields_desc'] = 'Fields of the groups that the **Suited group** rule can ask for. Each one ticked is created when you save this page, under *Group custom fields*; one that already exists is left as it is. Unticking a field does not delete it: that is done on the page of the group custom fields. Any other check box or number field of the groups can be used in the rule too.';
$string['featurelatestart'] = 'Starts late';
$string['featureparking'] = 'Parking spaces';
$string['featurespecialservice'] = 'Special service places';
$string['featurestation'] = 'Station nearby';
$string['featurestepfree'] = 'Step-free access';
$string['featuretwowheelers'] = 'Motorcycle and bicycle places';
$string['featurevisitors'] = 'For visitors';
$string['fieldaddress'] = 'Address';
$string['fieldcategory'] = 'Distribution';
$string['fieldlocation'] = 'Location';
$string['fieldseats'] = 'Seats';
$string['gradecountedof'] = '{$a->counted} of {$a->total}';
$string['graderange'] = '{$a->low}–{$a->high}';
$string['gradesourcelabel'] = 'Grade: {$a}';
$string['groupdist:distribute'] = 'Distribute participants into course groups';
$string['groupdist:viewauditlog'] = 'View the distribution audit log';
$string['groupnewmembers'] = '{$a} new members';
$string['groupsourcelabel'] = 'Group: {$a}';
$string['idnumbercolumn'] = 'ID number';
$string['ignoregrouped'] = 'Ignore users already in the selected groups';
$string['ignoregrouped_help'] = 'Whether participants who already belong to one of the selected groups take part in the distribution. Either way they stay where they are: nobody is moved or added to a second group.

* Ticked: they are left out, and the rules do not count them.
* Not ticked: the rules count them as members of their groups. **Keep apart** steers the others away from a value they hold, **Keep together** sends the others who share their value to their group, and **Balance across groups** counts them in the balance.

When to use each one:

* Placing people who enrolled after the groups were filled, whatever their values: ticked.
* Completing groups that must stay balanced, or that may hold only one mentor each: not ticked.

**Example**: a group already has a mentor and a rule keeps mentors apart. Ticked, a second mentor may land in it; not ticked, the second mentor goes to another group.';
$string['includefutureenrol'] = 'Include future-start enrolments';
$string['includefutureenrol_help'] = 'Whether participants whose enrolment starts at a later date take part in the distribution.

* Ticked: they are placed now, together with those who already started.
* Not ticked: only those whose enrolment has started are placed.

When to use each one:

* Forming the groups before the course begins: ticked.
* A course with several intakes, where each one gets its groups when it starts: not ticked.

**Example**: today is 10 March and some enrolments start on 1 April. Ticked, those participants get a group today; not ticked, they are left for a later distribution.

It has an effect only while "Include only active enrolments" is ticked: without that filter everybody enrolled takes part, whatever the dates.';
$string['kit_allgroupings'] = 'Every grouping';
$string['kit_alwaysshown'] = 'Always shown';
$string['kit_any'] = 'Any';
$string['kit_cards'] = 'Cards';
$string['kit_clearall'] = 'Clear all';
$string['kit_clearfilters'] = 'Clear filters';
$string['kit_cleartext'] = 'Clear text';
$string['kit_columns'] = 'Columns';
$string['kit_columnsets'] = 'Sets';
$string['kit_count'] = '{$a->count} {$a->things}';
$string['kit_defaultcolumns'] = 'Default columns';
$string['kit_download'] = 'Download';
$string['kit_facetchip'] = '{$a->facet}: {$a->value}';
$string['kit_favourites'] = 'Favourites';
$string['kit_favouritescount'] = 'Favourites ({$a})';
$string['kit_filters'] = 'Filters';
$string['kit_filtersinforce'] = 'Filters: {$a} in force';
$string['kit_groupby'] = 'Group by';
$string['kit_grouping'] = 'Grouping';
$string['kit_list'] = 'List';
$string['kit_more'] = '{$a} more: refine the search.';
$string['kit_moregrouping'] = '{$a} more: refine the search or pick a grouping.';
$string['kit_new'] = 'New';
$string['kit_nomatch'] = 'No option matches.';
$string['kit_organise'] = 'Organise';
$string['kit_removefilter'] = 'Remove filter {$a}';
$string['kit_resetwidths'] = 'Reset column widths';
$string['kit_searchchip'] = 'Search: {$a}';
$string['kit_searchoptions'] = 'Search {$a} options';
$string['kit_show'] = 'Show results';
$string['kit_showcount'] = 'Show {$a}';
$string['kit_sortby'] = 'Sort by';
$string['kit_startfilter'] = 'Start with a filter';
$string['kit_table'] = 'Table';
$string['kit_view'] = 'View';
$string['kit_viewauto'] = 'Automatic';
$string['kit_viewautohint'] = 'Cards on a narrow screen';
$string['legenddirty'] = 'unsaved change';
$string['legendlocked'] = 'locked: the group has members (press the lock for why)';
$string['legendnoseats'] = '"{$a}" not set';
$string['legendover'] = 'members above "{$a}"';
$string['loadingfailed'] = 'The groups could not be loaded.';
$string['loadingretry'] = 'Try again';
$string['loadingrows'] = 'Loading groups...';
$string['loadmoregroups'] = 'Show more groups';
$string['locatenone'] = 'There is no expired location to ask for now.';
$string['locatenow'] = 'Locate now';
$string['locatequeued'] = '{$a} locations will be asked for again in the background. The figures change once they arrive: open this page again in a few minutes.';
$string['locatequeuedone'] = '1 location will be asked for again in the background. The figures change once it arrives: open this page again in a few minutes.';
$string['lockbuttonparticipation'] = 'Why participation is locked for {$a}';
$string['lockbuttonvisibility'] = 'Why visibility is locked for {$a}';
$string['lockcurrent'] = 'Current';
$string['lockhowheading'] = 'To change it';
$string['lockhowto'] = 'Empty the group on its Members page, change the setting, then add the members back. Or create a group with the setting you want and move the members to it.';
$string['locklead'] = 'Locked for {$a->group}: the group has {$a->members} members.';
$string['lockmemberslink'] = 'Open the Members page';
$string['lockmodeall'] = 'All course participants can see who is in the group.';
$string['lockmodemembers'] = 'Participants outside the group cannot see the group or its members.';
$string['lockmodenone'] = 'Only teachers can see the group and its members.';
$string['lockmodeown'] = 'Members see that they are in the group, but not who else is.';
$string['lockparticipationwhat'] = 'With participation on, the group is offered in the group menu of activities in separate or visible groups mode.';
$string['locktitleparticipation'] = 'Why participation is locked';
$string['locktitlevisibility'] = 'Why visibility is locked';
$string['locktooltip'] = 'Why is this locked?';
$string['lockwhyheading'] = 'Why it can\'t be changed now';
$string['lockwhyparticipation'] = 'It is locked together with the visibility: once the group has members, Moodle keeps both as they were when the members joined.';
$string['lockwhyvisibility'] = 'The members joined under this setting, and it decides who can see them. A change would expose or hide their membership, so Moodle allows it only while the group is empty.';
$string['maxaffinityrules'] = 'Maximum affinity rules';
$string['maxaffinityrules_desc'] = 'Upper limit of affinity rules accepted per distribution. A validation guardrail — the allocation cost grows roughly linearly with the number of rules.';
$string['memberscolumn'] = 'Members';
$string['memberscolumnunit'] = 'members';
$string['membersnotshown'] = '+ {$a} members not shown in the sample';
$string['messageprovider:applyresult'] = 'Outcome of a background participant distribution';
$string['modeapart'] = 'Keep apart';
$string['modebalance'] = 'Balance across groups';
$string['modenearest'] = 'Nearest group';
$string['modesuited'] = 'Suited group';
$string['modesuitednofeature'] = 'Suited group (the groups have no check box or number field)';
$string['modetogether'] = 'Keep together';
$string['nearestabout'] = 'about {$a} km';
$string['nearestfarboth'] = 'who lives more than {$a->far} km away is measured from "{$a->city}" (another city) or "{$a->state}" (another state)';
$string['nearestfarcity'] = 'who lives more than {$a->far} km away is measured from "{$a->city}" (another city)';
$string['nearestfarnone'] = 'who lives more than {$a->far} km away is placed by the other rules';
$string['nearestfarstate'] = 'who lives more than {$a->far} km away is measured from "{$a->state}" (another state)';
$string['nearestfew'] = 'fewer than {$a} participants';
$string['nearestfromcity'] = 'from where people of another city arrive';
$string['nearestfromhome'] = 'from the address';
$string['nearestfromstate'] = 'from where people of another state arrive';
$string['nearestgroupkm'] = '{$a->group} ({$a->distance})';
$string['nearestgroupmore'] = '{$a->group} and {$a->count} more';
$string['nearestinnearest'] = 'In their nearest group';
$string['nearestkm'] = '{$a} km';
$string['nearestlongest'] = 'Longest';
$string['nearestmeasured'] = 'Measured';
$string['nearestneeds'] = 'To distribute participants by distance, install the address plugins: local_address, profilefield_address and customfield_address.';
$string['nearestnoaddress'] = 'no located address';
$string['nearestrule'] = '{$a->field} → nearest group, in steps of {$a->tolerance} km';
$string['nearestruleexact'] = '{$a} → nearest group';
$string['nearestunderone'] = 'under 1 km';
$string['nearestverdict'] = '{$a->average} on average, {$a->longest} the longest; {$a->nearest} of {$a->measured} in their nearest group.';
$string['nearestverdictfew'] = '{$a->nearest} of {$a->measured} in their nearest group. Distances are told from {$a->min} participants on.';
$string['nearestverdictnobody'] = 'No participant was measured.';
$string['nearestverdictpart'] = '{$a->average} on average, {$a->longest} the longest, without the groups of fewer than {$a->min}; {$a->nearest} of {$a->measured} in their nearest group.';
$string['nearestwhyequal'] = 'Nearer, but equally near for the rule: {$a}.';
$string['nearestwhyfull'] = 'Nearer, but full: {$a}.';
$string['nearestwhyopen'] = 'Nearer, with a place left: {$a}. Another rule may have kept this participant here.';
$string['nomatch'] = 'No groups match the search and filters.';
$string['noopallplaced'] = 'Every participant who matches the filters already belongs to one of the selected groups, so there is nothing to add.';
$string['noopheading'] = 'This run would not add anyone';
$string['noophintignoregrouped'] = 'The "Ignore users already in the selected groups" filter is on, so anyone a previous run already placed is left out.';
$string['noopnocandidates'] = 'No course participant matches the filters shown above, so there is nobody to distribute.';
$string['noopnogroups'] = 'None of the selected groups exist any more — they were deleted while this preview was open. Go back and choose the groups again.';
$string['noopnoroom'] = 'Participants match the filters, but no group can take them: either every group is full, or the only ones with room are groups they already belong to. Adjust the seats, the overbooking, or the selected groups.';
$string['nopicture'] = 'No picture';
$string['noseatsnote'] = '{$a->noseats} of the {$a->total} selected groups have no "{$a->field}" value — they are treated as unlimited.';
$string['notavailable'] = 'Not available';
$string['nothingtoapply'] = 'The distribution would not add any members, so nothing was applied.';
$string['overbook'] = 'Overbooking per group';
$string['overbook_help'] = 'How many participants each group may receive beyond its declared seats.

* 0: no group goes over its seats.
* A higher number: every group with seats may go over them by up to that many.

When to use each one:

* Rooms or labs with a fixed number of places: 0.
* Groups that usually lose a few participants in the first weeks: a small number.

**Example**: with 30 seats and an overbooking of 2, a group takes at most 32 participants, the ones it already has included.

It has an effect only while seats are respected, and groups without a seat number have no limit either way.';
$string['pagernext'] = 'Next page';
$string['pagerprevious'] = 'Previous page';
$string['pagerrange'] = '{$a->from}-{$a->to} of {$a->total}';
$string['pagesize'] = 'Groups per page';
$string['passwordreload'] = 'Shown when the column is shown';
$string['pluginname'] = 'Group distribution';
$string['previewcapped'] = 'Preview limited to {$a->cap} of {$a->total} groups. Applying the distribution covers all groups normally.';
$string['previewdistribution'] = 'Preview distribution';
$string['previewnothingsaved'] = 'Preview of the distribution into {$a} selected groups. Nothing has been saved yet — memberships are only written when you apply.';
$string['previewstale'] = 'Enrolments or groups changed, or the plugin was updated, while previewing. Reload the preview before applying.';
$string['privacy:metadata:core_group'] = 'A distribution adds the participants to the selected course groups; the plugin exports and deletes the memberships it added.';
$string['privacy:metadata:core_message'] = 'A course group can have a conversation; for each membership it added, the plugin exports the messages of the group\'s conversation and deletes the user\'s data in it along with the membership.';
$string['privacy:metadata:local_groupdist_run'] = 'One snapshot per applied distribution run: who ran it and the inputs the plan was computed from.';
$string['privacy:metadata:local_groupdist_run:courseid'] = 'The course the distribution ran in.';
$string['privacy:metadata:local_groupdist_run:optionsjson'] = 'The distribution options as chosen at apply time, the affinity rules among them with the answer a suited group rule looks for.';
$string['privacy:metadata:local_groupdist_run:rulesjson'] = 'The affinity rules, with source labels resolved at apply time and, for a suited group rule, the answer it looks for and the group field it asks for. When participants of the run had that answer, it is erased, here and in the options, with the last of them.';
$string['privacy:metadata:local_groupdist_run:status'] = 'The run outcome (completed, partial or aborted).';
$string['privacy:metadata:local_groupdist_run:timecreated'] = 'When the run was applied.';
$string['privacy:metadata:local_groupdist_run:userid'] = 'The user who applied the distribution (0 after pseudonymisation).';
$string['privacy:metadata:local_groupdist_run:warningsjson'] = 'The warnings of the run. A warning can name a rule value that at least two participants shared (a value a keep-apart rule could not spread, or a keep-together value that was split); it is kept when one of them is deleted.';
$string['privacy:metadata:local_groupdist_run_user'] = 'Per-participant snapshot of a run: the rule values at apply time, the planned group and the write outcome.';
$string['privacy:metadata:local_groupdist_run_user:groupid'] = 'The group the participant was planned into.';
$string['privacy:metadata:local_groupdist_run_user:userid'] = 'The participant (0 after pseudonymisation).';
$string['privacy:metadata:local_groupdist_run_user:valuesjson'] = 'The participant\'s value for each rule at apply time (profile field values, cohort and group membership flags, and the final grade of a grade item rule). For a nearest group rule, in the place of the address: how many whole kilometres the participant was from their group and from the nearest one, whether that was measured from their address or from where people of another city or state arrive, and which groups were nearer; or that no distance was measured, because the address had no known location, or was far from every group and the rule had no located arrival point for it. Blanked on pseudonymisation.';
$string['privacy:metadata:local_groupdist_run_user:writestatus'] = 'Whether the membership was written, failed, was unnecessary or found no seat.';
$string['privacy:metadata:preference:bulkeditcols'] = 'The columns the user chose to show on the bulk edit groups table, and the group custom fields they have already seen there.';
$string['privacy:metadata:preference:bulkeditwidths'] = 'The widths the user gave the columns of the bulk edit groups table, in pixels.';
$string['recapcohort'] = 'Cohort: {$a}';
$string['recapoverbook'] = 'Overbooking: up to +{$a} per group';
$string['recaprole'] = 'Role: {$a}';
$string['recaprule'] = '{$a->index} · {$a->mode}: {$a->label}';
$string['reshuffle'] = 'Shuffle again';
$string['reshuffleshort'] = 'Shuffle';
$string['resizecolumn'] = 'Resize the {$a} column';
$string['revealhide'] = 'Hide {$a}';
$string['revealkeyhide'] = 'Hide enrolment key';
$string['revealkeyname'] = 'Show enrolment key of {$a}';
$string['revealkeyshow'] = 'Show enrolment key';
$string['revealname'] = 'Show {$a->column} of {$a->group}';
$string['revealshow'] = 'Show {$a}';
$string['rowtitle'] = '{$a->name} (#{$a->id})';
$string['ruleaddressonlynearest'] = 'An address is only used to measure a distance.';
$string['ruleaddresstaken'] = '{$a} — another rule already goes by distance (unavailable)';
$string['ruleanswer'] = 'Answer';
$string['ruleanswerlabel'] = 'Rule {$a} answer';
$string['rulearrivalcity'] = 'From another city';
$string['rulearrivalcityhint'] = 'Where they arrive, such as the coach station: a postcode, an address or coordinates.';
$string['rulearrivalstate'] = 'From another state';
$string['rulearrivalstatehint'] = 'Where they arrive, such as the airport: a postcode, an address or coordinates.';
$string['rulechooseanswer'] = 'Choose the answer…';
$string['rulechoosecohort'] = 'Choose the cohort…';
$string['rulechoosefeature'] = 'Choose the group field…';
$string['rulechoosefield'] = 'Choose the field…';
$string['rulechoosegrade'] = 'Choose the grade item…';
$string['rulechoosegroup'] = 'Choose the group…';
$string['ruleclearsource'] = 'Clear the source chosen for rule {$a}';
$string['rulecohortlabel'] = 'Rule {$a} cohort';
$string['rulecohortsearchlabel'] = 'Rule {$a} cohort search';
$string['ruleconnector'] = 'and also';
$string['ruledelete'] = 'Remove rule {$a}';
$string['rulefarlabel'] = 'Rule {$a}: distance from which people count as coming from far';
$string['rulefarnever'] = '— (never)';
$string['rulefeaturelabel'] = 'Rule {$a} group field';
$string['rulefieldlabel'] = 'Rule {$a} field';
$string['rulegradelabel'] = 'Rule {$a} grade item';
$string['rulegradeonlybalance'] = 'A grade item can only be balanced across groups.';
$string['rulegroupdestinationblocked'] = '{$a} — a destination of this run (unavailable)';
$string['rulegrouplabel'] = 'Rule {$a} group';
$string['rulegroupsearchlabel'] = 'Rule {$a} group search';
$string['ruleis'] = 'is';
$string['ruleisnot'] = 'is not';
$string['rulemember'] = 'belongs to it';
$string['rulemodelabel'] = 'Rule {$a} strategy';
$string['rulemovedown'] = 'Move rule {$a} down';
$string['rulemoveup'] = 'Move rule {$a} up';
$string['rulemust'] = 'Must';
$string['rulemustlabel'] = 'Rule {$a} strength';
$string['rulenearestaway'] = 'away are measured from where they arrive';
$string['rulenearestequal'] = 'of one another count as equally near';
$string['rulenearestfar'] = 'People who live more than';
$string['rulenearestwithin'] = 'Groups within';
$string['rulenegatelabel'] = 'Rule {$a} condition';
$string['rulenonmember'] = 'does not belong to it';
$string['ruleprefer'] = 'Prefer';
$string['rulereportheading'] = 'Rules report';
$string['rulereportkept'] = 'Includes {$a} participants already in these groups.';
$string['rulereportkeptone'] = 'Includes 1 participant already in these groups.';
$string['rulereportmore'] = '… and {$a} more values';
$string['rulereportnograde'] = '{$a} participants without a grade';
$string['rulereportnogradeone'] = '1 participant without a grade';
$string['rulereportnotmeasured'] = '{$a} participants not measured';
$string['rulereportnotmeasuredone'] = '1 participant not measured';
$string['rulereportnovalue'] = '{$a} participants without a value';
$string['rulereportnovalueone'] = '1 participant without a value';
$string['rulereportsplit'] = 'split across {$a} groups';
$string['rulereportviolations'] = '{$a} repeated inside a group';
$string['rulesearchcount'] = '{$a} results';
$string['rulesearchcountone'] = '1 result';
$string['rulesearchnogroups'] = 'No matching groups';
$string['rulesearchnoresults'] = 'No matching cohorts';
$string['rulesearchresults'] = 'Search results for rule {$a}';
$string['rulesprioritynote'] = 'Every rule applies at the same time (AND). The order sets the priority: when rules conflict, or a cluster must be split for lack of seats, the rule higher up prevails and the violation is counted against the one further down — always with a warning in the preview.';
$string['rulestatusaverage'] = 'average {$a->average} · overall {$a->overall}';
$string['rulestatusbalance'] = '{$a->value} {$a->count} · ideal {$a->ideal}';
$string['rulestatusnearest'] = '{$a} on average';
$string['rulestatusrepeats'] = '{$a} repeated';
$string['rulestatussuited'] = '{$a} served';
$string['rulestatusunsuited'] = '{$a} not served';
$string['rulestatusvalues'] = '{$a} values';
$string['rulesuitedanswer'] = 'Whoever\'s answer';
$string['rulesuitedgroups'] = 'goes to groups';
$string['rulesuitedmember'] = 'Whoever';
$string['rulesuitedunanswered'] = 'No answer:';
$string['ruletolerancelabel'] = 'Rule {$a}: distance within which groups are equally near';
$string['ruletypecohort'] = 'Cohort';
$string['ruletypefield'] = 'Profile field';
$string['ruletypegrade'] = 'Grade item';
$string['ruletypegroup'] = 'Group';
$string['ruletypelabel'] = 'Rule {$a} type';
$string['ruleunansweredlabel'] = 'Rule {$a}: who has no answer';
$string['ruleunansweredno'] = 'the rule does not apply';
$string['ruleunansweredyes'] = 'the rule applies too';
$string['rulewith'] = 'with';
$string['rulewithlabel'] = 'Rule {$a}: groups with or without the field';
$string['rulewithout'] = 'without';
$string['samplesheading'] = 'Distribution sample — up to 5 participants per group';
$string['savedchanges'] = 'Saved {$a} changes.';
$string['savedconversations'] = 'Group messaging is on, in a new conversation with every member, for: {$a}';
$string['savefailedcells'] = '{$a} change(s) could not be saved. The cells are marked in the table: correct them and save again.';
$string['savingprogress'] = 'Saving… ({$a->done}/{$a->total})';
$string['scopeall'] = 'All groups';
$string['scopelabel'] = 'Groups listed';
$string['scopeselected'] = 'Selected';
$string['searchlabel'] = 'Search groups by name';
$string['seatsignored'] = 'Seats not considered';
$string['seatssection'] = 'Seats and overbooking';
$string['selectedgroups'] = 'Selected groups ({$a})';
$string['selectedgroupsnote'] = 'The selection comes from the groups page. To change it, go back and select other groups.';
$string['selectedonpage'] = '{$a} selected on this page';
$string['selectgroup'] = 'Select {$a}';
$string['selectpage'] = 'Select all on this page';
$string['setmessagingconfirm'] = 'Turn on messaging for {$a} groups? Each creates a conversation with every member.';
$string['setmessagingconfirmbutton'] = 'Turn on for {$a}';
$string['setmessagingconfirmtitle'] = 'Turn on group messaging';
$string['setvalue'] = 'Set a value…';
$string['setvaluecommit'] = 'Set for {$a}';
$string['setvaluefield'] = 'Field';
$string['setvaluehint'] = 'The value is put in the table as unsaved changes: nothing is stored until you press "Save changes".';
$string['setvaluemore'] = 'and {$a} more';
$string['setvalueskiplockedparticipation'] = '{$a} group(s) skipped: participation is locked once a group has members.';
$string['setvalueskiplockedvisibility'] = '{$a} group(s) skipped: visibility is locked once a group has members.';
$string['setvalueskipother'] = '{$a} group(s) skipped: this field cannot be edited in their row.';
$string['setvalueskipunavailable'] = '{$a} group(s) skipped: their visibility hides the membership, so this setting stays off.';
$string['setvaluetitle'] = 'Set a value for {$a} groups';
$string['setvaluetitleone'] = 'Set a value for 1 group';
$string['setvalueunique'] = '{$a} must be unique in the course: the save refuses the same value for every group but one.';
$string['setvaluevalue'] = 'Value';
$string['showinggroups'] = 'Showing {$a->shown} of {$a->total} groups';
$string['stataverage'] = 'average new members per group';
$string['statcandidates'] = 'participants to distribute';
$string['statgroups'] = 'selected groups';
$string['statseats'] = 'declared seats + overbooking used';
$string['statushidden'] = '{$a} in hidden columns';
$string['statusnew'] = 'New';
$string['statusnone'] = 'No unsaved changes';
$string['statusshow'] = 'Show';
$string['statusshowunsaved'] = 'Show unsaved';
$string['statusunsaved'] = '{$a->changes} unsaved change(s) in {$a->groups} group(s)';
$string['statwarnings'] = 'warnings';
$string['suitedgroup'] = 'Should come here';
$string['suitedis'] = '{$a->field}: "{$a->answer}"';
$string['suitediserased'] = '{$a}: (answer removed from the log)';
$string['suitedisnot'] = '{$a->field}: not "{$a->answer}"';
$string['suitedisnoterased'] = '{$a}: not (answer removed from the log)';
$string['suitedmembers'] = 'Members of "{$a}"';
$string['suitednonmembers'] = 'Outside "{$a}"';
$string['suitednotserved'] = 'Not served';
$string['suitedoffer'] = '{$a->left} of {$a->total} left';
$string['suitedrule'] = '{$a->who} → {$a->groups}';
$string['suitedrulemust'] = '{$a->who} → {$a->groups} (must)';
$string['suitedverdict'] = '{$a->served} of {$a->total} participants who should go to {$a->groups} are there.';
$string['suitedverdictnobody'] = 'No participant of this run should go to {$a->groups}.';
$string['suitedwith'] = 'groups with {$a}';
$string['suitedwithout'] = 'groups without {$a}';
$string['task_apply_distribution'] = 'Apply participant distribution';
$string['task_cleanup_audit'] = 'Clean up expired distribution audit runs';
$string['unsavedchange'] = 'Unsaved change.';
$string['unsavedleave'] = 'Changes to {$a} group(s) have not been saved yet. Leave this page and discard them?';
$string['unsavedleavebutton'] = 'Leave and discard';
$string['unsavedtitle'] = 'Unsaved changes';
$string['useseats'] = 'Respect the groups\' "{$a}" field';
$string['useseats_help'] = 'Whether each group\'s "{$a}" value limits how many participants it receives.

* Ticked: a group takes participants until its members, the ones it already has included, reach that number plus the overbooking. Whoever does not fit anywhere is left without a group, and the preview says how many.
* Not ticked: the number is ignored and everybody is placed.

When to use each one:

* Groups that meet in rooms or labs of different sizes: ticked.
* Online groups, where only an even size matters: not ticked.

**Example**: a group with "{$a}" 30 and 12 members receives at most 18 more.

Groups without a value have no limit.';
$string['warningapart'] = '"{$a->value}" ({$a->field}) has more participants than available groups; {$a->count} placements repeat the value inside a group.';
$string['warningaparterased'] = 'A value of "{$a->field}" that has since been removed from the log had more participants than available groups; {$a->count} placements repeat it inside a group.';
$string['warningaparterasedone'] = 'A value of "{$a->field}" that has since been removed from the log had more participants than available groups; 1 placement repeats it inside a group.';
$string['warningapartmasked'] = 'A value of "{$a}" has more participants than available groups, so some placements repeat it inside a group.';
$string['warningapartone'] = '"{$a->value}" ({$a->field}) has more participants than available groups; 1 placement repeats the value inside a group.';
$string['warningcommslow'] = 'The communication subsystem is enabled: every membership triggers a room sync, so applying may take considerably longer.';
$string['warningcontradiction'] = 'Keep-together and keep-apart rules bound the same participants; the higher-priority rule, on "{$a->field}", prevailed in {$a->count} case(s).';
$string['warningcontradictionmasked'] = 'Keep-together and keep-apart rules bound the same participants; the higher-priority rule, on "{$a}", prevailed.';
$string['warningnearestnoarrival'] = '{$a->count} participants live more than {$a->far} km from every group, with no located arrival point to measure from, and were allocated by the other rules and by group size.';
$string['warningnearestnoarrivalmasked'] = 'Some participants live far from every group in the rule on "{$a}" and were allocated by the other rules and by group size.';
$string['warningnearestnoarrivalone'] = '1 participant lives more than {$a->far} km from every group, with no located arrival point to measure from, and was allocated by the other rules and by group size.';
$string['warningnearestnogroup'] = '{$a->count} selected groups have no located address: by the rule on "{$a->field}" they are used only when the others are full.';
$string['warningnearestnogroupmasked'] = 'Some selected groups have no located address: by the rule on "{$a}" they are used only when the others are full.';
$string['warningnearestnogroupone'] = '1 selected group has no located address: by the rule on "{$a->field}" it is used only when the others are full.';
$string['warningnearestnolocation'] = '{$a->count} participants have no known location in "{$a->field}" and were allocated by the other rules and by group size.';
$string['warningnearestnolocationmasked'] = 'Some participants have no known location in "{$a}" and were allocated by the other rules and by group size.';
$string['warningnearestnolocationone'] = '1 participant has no known location in "{$a->field}" and was allocated by the other rules and by group size.';
$string['warningnearestunmeasured'] = '{$a->count} participants could not be measured from "{$a->field}" and were allocated by the other rules and by group size.';
$string['warningnearestunmeasuredone'] = '1 participant could not be measured from "{$a->field}" and was allocated by the other rules and by group size.';
$string['warningnograde'] = '{$a->count} participants have no grade in "{$a->field}"; they were placed last and are not counted in the averages.';
$string['warningnogrademasked'] = 'Some participants have no grade in "{$a}"; they were placed last and are not counted in the averages.';
$string['warningnogradeone'] = '1 participant has no grade in "{$a->field}"; this participant was placed last and is not counted in the averages.';
$string['warningnoseats'] = '{$a->count} selected groups declare no "{$a->field}" value and are treated as unlimited.';
$string['warningnovalue'] = '{$a->count} participants have no value in "{$a->field}" and were allocated without the affinity rule.';
$string['warningnovaluemasked'] = 'Some participants have no value in "{$a}" and were allocated without the affinity rule.';
$string['warningnovalueone'] = '1 participant has no value in "{$a->field}" and was allocated without the affinity rule.';
$string['warningsplit'] = 'Participants with "{$a->value}" did not fit one group and were split across {$a->count} groups.';
$string['warningspliterased'] = 'Participants with a value that has since been removed from the log did not fit one group and were split across {$a} groups.';
$string['warningsuitedassumed'] = '{$a->count} participants have no answer in "{$a->field}" and were taken as if they should go to {$a->groups}.';
$string['warningsuitedassumedmasked'] = 'Some participants have no answer in "{$a}", and its rule was applied to them too.';
$string['warningsuitedassumedone'] = '1 participant has no answer in "{$a->field}" and was taken as if they should go to {$a->groups}.';
$string['warningsuitedmust'] = '{$a->count} participants stay without a group: they must go to {$a->groups}, and no group the rules allow had a place left.';
$string['warningsuitedmustmasked'] = 'Some participants stay without a group because of the rule on "{$a}".';
$string['warningsuitedmustone'] = '1 participant stays without a group: they must go to {$a->groups}, and no group the rules allow had a place left.';
$string['warningunassigned'] = '{$a} participants could not be placed in any group. Check the seats and the overbooking, and whether they already belong to the selected groups.';
$string['warningunsuited'] = '{$a->count} participants who should go to {$a->groups} were placed in other groups, for lack of a place there or because of a rule higher up.';
$string['warningunsuitedmasked'] = 'Some participants were placed outside the groups the rule on "{$a}" asks for.';
$string['warningunsuitedone'] = '1 participant who should go to {$a->groups} was placed in another group, for lack of a place there or because of a rule higher up.';
$string['wasname'] = 'Was: {$a}';
