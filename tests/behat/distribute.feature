@local @local_groupdist @javascript
Feature: Distribute participants into selected groups
  In order to fill course groups quickly and fairly
  As a teacher
  I need a bulk action that distributes participants into the groups I select

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Terry     | Teacher  |
      | student1 | Sam       | One      |
      | student2 | Sue       | Two      |
      | student3 | Sid       | Three    |
      | student4 | Sol       | Four     |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | student3 | C1     | student        |
      | student4 | C1     | student        |
    And the following "groups" exist:
      | name     | course | idnumber |
      | Group A  | C1     | GA       |
      | Group B  | C1     | GB       |
      | Lab team | C1     | LAB      |
    And the following "cohorts" exist:
      | name    | idnumber |
      | Mentors | ME       |

  Scenario: The injected button enables with a selection and opens the options form
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    Then the "Distribute participants" "button" should be disabled
    When I set the field "Groups" to "Group A (0)"
    Then the "Distribute participants" "button" should be enabled
    When I click on "Distribute participants" "button"
    Then I should see "Selected groups (1)"
    And I should see "Seats and overbooking"

  Scenario: Preview and apply a distribution into two groups
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0),Group B (0)"
    And I click on "Distribute participants" "button"
    And I press "Preview distribution"
    And I should see "Showing 2 of 2 groups"
    And I click on "Apply distribution" "button"
    Then I should see "Distribution applied: 4 memberships across 2 groups."

  Scenario: Shuffle again draws a new plan that applies
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0),Group B (0)"
    And I click on "Distribute participants" "button"
    And I press "Preview distribution"
    And I should see "Showing 2 of 2 groups"
    And I click on "Shuffle again" "button"
    And I should see "Showing 2 of 2 groups"
    # The apply form must carry the new seed with the matching fingerprint, or
    # the apply step refuses the plan as stale.
    And I click on "Apply distribution" "button"
    Then I should see "Distribution applied: 4 memberships across 2 groups."

  Scenario: A second run over the same groups says why it would add nobody
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0),Group B (0)"
    And I click on "Distribute participants" "button"
    And I press "Preview distribution"
    # A run that writes must not show the explanation. Only Behat sees that the
    # card actually hides: PHPUnit sees the payload, not the DOM.
    Then I should not see "This run would not add anyone"
    And I click on "Apply distribution" "button"
    Then I should see "Distribution applied: 4 memberships across 2 groups."
    # Everyone now sits in a selected group and "Ignore users already in the
    # selected groups" is on by default, so the second run has no candidates.
    When I set the field "Groups" to "Group A (2),Group B (2)"
    And I click on "Distribute participants" "button"
    And I press "Preview distribution"
    Then I should see "This run would not add anyone"
    And I should see "there is nobody to distribute"
    And I should see "so anyone a previous run already placed is left out"
    And the "Apply distribution" "button" should be disabled
    And I should not see "Distribution sample"

  Scenario: The audit log records an applied distribution under course reports
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0),Group B (0)"
    And I click on "Distribute participants" "button"
    And I press "Preview distribution"
    And I click on "Apply distribution" "button"
    And I am on the "Course 1" "course" page
    And I navigate to "Reports" in current page administration
    And I click on "Distribution log" "link"
    Then I should see "Terry Teacher"
    And I should see "4 / 4"
    When I click on "View" "link"
    Then I should see "Applied by: Terry Teacher"
    And I should see "Group A"
    And I should see "Showing 2 of 2 groups"
    # The expected outcome carries no badge; only the exceptional ones do.
    # Scoped to the badge itself: the run meta line reads "... memberships
    # written", so a whole-page check would fail whatever the badges do.
    And "//span[contains(@class, 'badge')][normalize-space() = 'written']" "xpath_element" should not exist

  Scenario: A group section opens with five participants and offers the rest
    Given the following "users" exist:
      | username | firstname | lastname |
      | student5 | Sky       | Five     |
      | student6 | Sal       | Six      |
      | student7 | Sky       | Seven    |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student5 | C1     | student |
      | student6 | C1     | student |
      | student7 | C1     | student |
    And I am on the "Course 1" "groups" page logged in as "teacher1"
    # One target group, so all seven participants land in the same section.
    When I set the field "Groups" to "Group A (0)"
    And I click on "Distribute participants" "button"
    And I press "Preview distribution"
    And I click on "Apply distribution" "button"
    And I am on the "Course 1" "course" page
    And I navigate to "Reports" in current page administration
    And I click on "Distribution log" "link"
    And I click on "View" "link"
    Then I should see "Show 2 more"
    And I should see "7"
    When I click on "Show 2 more" "link"
    Then I should not see "Show 2 more"

  Scenario: The audit log searches the run by participant and by group name
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0),Group B (0)"
    And I click on "Distribute participants" "button"
    And I press "Preview distribution"
    And I click on "Apply distribution" "button"
    And I am on the "Course 1" "course" page
    And I navigate to "Reports" in current page administration
    And I click on "Distribution log" "link"
    And I click on "View" "link"
    Then I should see "Sam One"
    And I should see "Sue Two"
    When I set the field "Search participants" to "Sam"
    And I press "Search"
    Then I should see "Sam One"
    And I should not see "Sue Two"
    When I set the field "Search participants" to ""
    And I set the field "Search groups" to "Group B"
    And I press "Search"
    Then I should see "Group B"
    And I should not see "Group A"

  Scenario: Build field and cohort affinity rules and see them echoed in the preview recap
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0),Group B (0)"
    And I click on "Distribute participants" "button"
    And I click on "Add rule" "button"
    And I set the field "Rule 1 field" to "City"
    And I set the field "Rule 1 strategy" to "Keep apart"
    And I click on "Add rule" "button"
    And I set the field "Rule 2 type" to "Cohort"
    And I set the field "Rule 2 cohort" to "Mentors"
    And I press "Preview distribution"
    Then I should see "1 · Keep apart: City"
    And I should see "2 · Keep together: Cohort: Mentors"
    And I should see "Rules report"

  Scenario: Balance a field across groups and read its table in the rules report
    Given the following "users" exist:
      | username | firstname | lastname | city      |
      | student5 | Ana       | Five     | Fortaleza |
      | student6 | Bia       | Six      | Fortaleza |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student5 | C1     | student |
      | student6 | C1     | student |
    And I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0),Group B (0)"
    And I click on "Distribute participants" "button"
    And I click on "Add rule" "button"
    And I set the field "Rule 1 field" to "City"
    And I set the field "Rule 1 strategy" to "Balance across groups"
    And I press "Preview distribution"
    Then I should see "1 · Balance across groups: City/town"
    And I should see "R1 City/town: Fortaleza 1 · ideal 1.0"
    And I click on "Balance across groups: City/town" "text" in the "[data-region='rulereport']" "css_element"
    And I should see "Every group within 1 of the ideal"
    And I should see "ideal 1.0" in the "[data-region='rulereport']" "css_element"

  Scenario: Send who needs something to the group that has it
    Given the following "custom field categories" exist:
      | name   | component  | area  | itemid |
      | Venues | core_group | group | 0      |
    And the following "custom fields" exist:
      | name    | category | type   | shortname |
      | Parking | Venues   | number | parking   |
    And the following "groups" exist:
      | name    | course | idnumber | customfield_parking |
      | Venue P | C1     | VP       | 2                   |
    And the following "users" exist:
      | username | firstname | lastname | city   |
      | driver1  | Dan       | Driver   | Recife |
    And the following "course enrolments" exist:
      | user    | course | role    |
      | driver1 | C1     | student |
    And I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0),Venue P (0)"
    And I click on "Distribute participants" "button"
    And I click on "Add rule" "button"
    And I set the field "Rule 1 field" to "City"
    And I set the field "Rule 1 strategy" to "Suited group"
    # A row left half filled comes back with its number instead of vanishing from the preview.
    And I press "Preview distribution"
    And I should see "Rule 1 is incomplete"
    And I set the field "Rule 1 answer" to "recife"
    And I set the field "Rule 1 group field" to "Parking"
    And I press "Preview distribution"
    Then I should see "→ groups with Parking"
    And I should see "R1 City/town: 1 served"
    And I click on "groups with Parking" "text" in the "[data-region='rulereport']" "css_element"
    And I should see "1 of 1 participants who should go to groups with Parking are there."
    # The second line of the row is drawn again from what the preview posted back.
    And I click on "Back and adjust" "button"
    And the field "Rule 1 answer" matches value "recife"
    And the field "Rule 1 group field" matches value "Parking"
    And I press "Preview distribution"
    And I click on "Apply distribution" "button"
    And I should see "Distribution applied: 5 memberships across 2 groups."

  # Skipped where the optional address plugins are not installed.
  Scenario: Send participants to the nearest group by an address field
    Given the "local_address" plugin is installed
    And the "profilefield_address" plugin is installed
    And the "customfield_address" plugin is installed
    And the following "custom profile fields" exist:
      | datatype | shortname | name         |
      | address  | home      | Home address |
    And I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0),Group B (0)"
    And I click on "Distribute participants" "button"
    And I click on "Add rule" "button"
    And I set the field "Rule 1 field" to "Home address"
    # The mode comes with the field, and the line below it says that nobody could be measured yet.
    Then the field "Rule 1 strategy" matches value "Nearest group"
    And I should see "0 of 4 participants located, 0 of 2 groups."
    And I should see "The groups need an address"
    And I set the field "From another city" to "nowhere"
    And I press "Preview distribution"
    And I should see "Rule 1: the place in \"From another city\" could not be located."
    And I set the field "From another city" to "-23.516, -46.624"
    And I press "Preview distribution"
    And I should see "1 · Nearest group: Home address → nearest group, in steps of 2 km"
    And I should see "4 participants have no known location"
    And I click on "Nearest group: Home address" "text" in the "[data-region='rulereport']" "css_element"
    And I should see "No participant was measured."

  Scenario: Balance the groups' average grades by a grade item
    Given the following "grade items" exist:
      | itemname | course |
      | Midterm  | C1     |
    And the following "grade grades" exist:
      | gradeitem | user     | grade |
      | Midterm   | student1 | 90    |
      | Midterm   | student2 | 80    |
      | Midterm   | student3 | 70    |
      | Midterm   | student4 | 60    |
    And I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0),Group B (0)"
    And I click on "Distribute participants" "button"
    And I click on "Add rule" "button"
    And I set the field "Rule 1 type" to "Grade item"
    And I set the field "Rule 1 grade item" to "Midterm"
    Then the field "Rule 1 strategy" matches value "Balance across groups"
    And I press "Preview distribution"
    And I should see "1 · Balance across groups: Grade: Midterm"
    And I click on "Balance across groups: Grade: Midterm" "text" in the "[data-region='rulereport']" "css_element"
    And I should see "Group averages within 0.00 of the overall average"

  Scenario: Build a rule sourced from an existing course group and keep it across a round trip
    Given the following "group members" exist:
      | user     | group |
      | student1 | LAB   |
      | student2 | LAB   |
    And I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0),Group B (0)"
    And I click on "Distribute participants" "button"
    And I click on "Add rule" "button"
    And I set the field "Rule 1 type" to "Group"
    And I set the field "Rule 1 group" to "Lab team"
    And I set the field "Rule 1 strategy" to "Keep apart"
    And I press "Preview distribution"
    Then I should see "1 · Keep apart: Group: Lab team"
    And I should see "Rules report"
    # Back and adjust re-hydrates the builder from the stored rules through
    # kindOf() in rules.js: a source key it does not recognise renders into the
    # field select, which does not contain it, and the rule loses its source.
    When I press "Back and adjust"
    Then the field "Rule 1 type" matches value "Group"
    And the field "Rule 1 group" matches value "Lab team"
    And the field "Rule 1 strategy" matches value "Keep apart"

  Scenario: A group this run writes into cannot be its own rule source
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0),Group B (0)"
    And I click on "Distribute participants" "button"
    And I click on "Add rule" "button"
    And I set the field "Rule 1 type" to "Group"
    Then I should see "Group A — a destination of this run (unavailable)"
    And I should see "Lab team"
    # The marker text is cosmetic; the guard is the disabled attribute, asserted
    # in both directions on options scoped to the rule's source select.
    And the "//select[@data-action='source']/option[contains(., 'a destination of this run (unavailable)')]" "xpath_element" should be disabled
    And the "//select[@data-action='source']/option[contains(., 'Lab team')]" "xpath_element" should be enabled
    # With the filter off its members stay in it too, so the group is still no
    # usable source.
    When I set the field "Ignore users already in the selected groups" to "0"
    And I click on "Add rule" "button"
    And I set the field "Rule 2 type" to "Group"
    Then the "(//select[@data-action='source'])[2]/option[contains(., 'a destination of this run (unavailable)')]" "xpath_element" should be disabled

  @javascript
  Scenario: Pick, clear and re-pick a group when the picker is a search
    # Past options_form::GROUP_MENU_LIMIT (25 groups) the picker is a search
    # box: pick a value, clear it and pick another without deleting the rule.
    #
    # This cannot catch an unclickable suggestion list: Behat clicks through the
    # driver rather than hit-testing the paint, so it passes even when the list
    # sits under other content. The list's layout is pinned by
    # bootstrap_compat_test::test_the_source_suggestion_list_is_laid_out().
    Given the following "groups" exist:
      | name      | course | idnumber |
      | Turma 000 | C1     | T000     |
      | Turma 001 | C1     | T001     |
      | Turma 002 | C1     | T002     |
      | Turma 003 | C1     | T003     |
      | Turma 004 | C1     | T004     |
      | Turma 005 | C1     | T005     |
      | Turma 006 | C1     | T006     |
      | Turma 007 | C1     | T007     |
      | Turma 008 | C1     | T008     |
      | Turma 009 | C1     | T009     |
      | Turma 010 | C1     | T010     |
      | Turma 011 | C1     | T011     |
      | Turma 012 | C1     | T012     |
      | Turma 013 | C1     | T013     |
      | Turma 014 | C1     | T014     |
      | Turma 015 | C1     | T015     |
      | Turma 016 | C1     | T016     |
      | Turma 017 | C1     | T017     |
      | Turma 018 | C1     | T018     |
      | Turma 019 | C1     | T019     |
      | Turma 020 | C1     | T020     |
      | Turma 021 | C1     | T021     |
      | Turma 022 | C1     | T022     |
    And I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0),Group B (0)"
    And I click on "Distribute participants" "button"
    And I click on "Add rule" "button"
    And I set the field "Rule 1 type" to "Group"
    And I set the field "Rule 1 group search" to "Lab team"
    And I click on "Lab team" "button"
    Then I should see "Lab team"
    # The search box gives way to the chosen value, so the row reads as settled.
    And "Rule 1 group search" "field" should not exist
    # Clearing brings the search back, and a different group can be chosen
    # without deleting the rule.
    When I click on "Clear the source chosen for rule 1" "button"
    Then "Rule 1 group search" "field" should exist
    When I set the field "Rule 1 group search" to "Turma 007"
    And I click on "Turma 007" "button"
    Then I should see "Turma 007"
    And I press "Preview distribution"
    And I should see "1 · Keep together: Group: Turma 007"
