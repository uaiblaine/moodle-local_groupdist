@local @local_groupdist @javascript
Feature: Bulk edit group custom fields
  In order to keep group capacity data complete
  As a teacher
  I need to edit the custom fields of many groups at once

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Terry     | Teacher  |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the following "groups" exist:
      | name    | course | idnumber |
      | Group A | C1     | GA       |
      | Group B | C1     | GB       |

  Scenario: Set a value on the selected groups through the dock, then save
    Given the following "groups" exist:
      | name    | course | idnumber |
      | Group C | C1     | GC       |
    And I am on the "Course 1" "groups" page logged in as "teacher1"
    # A window tall enough for the whole table: once a row is selected, the dock sticks to the
    # window's foot and covers the rows it passes, and WebDriver clicks a row in view without scrolling.
    And I change window size to "large"
    When I set the field "Groups" to "Group A (0),Group B (0),Group C (0)"
    And I click on "Bulk edit groups" "button"
    And I wait until the page is ready
    Then "[data-region='dock']" "css_element" should not be visible
    When I click on "Select Group A" "checkbox"
    And I click on "Select Group B" "checkbox"
    And I wait until the page is ready
    Then I should see "2 selected on this page" in the "[data-region='dock']" "css_element"
    When I click on "Set a value…" "button" in the "[data-region='dock']" "css_element"
    And I wait until the page is ready
    And I set the field "Field" to "Seats"
    And I wait until the page is ready
    And I set the field "Value" to "12"
    And I click on "Set for 2" "button" in the "Set a value for 2 groups" "dialogue"
    And I wait until the page is ready
    Then I should see "2 unsaved change(s) in 2 group(s)"
    And the field with xpath "//input[@aria-label='Seats, Group A']" matches value "12"
    And the field with xpath "//input[@aria-label='Seats, Group C']" matches value ""
    When I click on "Save changes" "button"
    Then I should see "Saved 2 changes."
    When I am on the "Course 1" "groups" page
    And I set the field "Groups" to "Group A (0),Group B (0),Group C (0)"
    And I click on "Bulk edit groups" "button"
    And I wait until the page is ready
    Then "//tr[contains(., 'Group A')]//input[@type='number'][@value='12']" "xpath_element" should exist
    And "//tr[contains(., 'Group B')]//input[@type='number'][@value='12']" "xpath_element" should exist
    And "//tr[contains(., 'Group C')]//input[@type='number'][@value='12']" "xpath_element" should not exist

  Scenario: A locked visibility is skipped by "Set a value", and the dialog says so
    Given the following "users" exist:
      | username | firstname | lastname |
      | student1 | Sam       | Student  |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following "group members" exist:
      | user     | group |
      | student1 | GA    |
    And I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (1),Group B (0)"
    And I click on "Bulk edit groups" "button"
    And I wait until the page is ready
    And I click on "Select all on this page" "checkbox"
    And I wait until the page is ready
    And I click on "Set a value…" "button" in the "[data-region='dock']" "css_element"
    And I wait until the page is ready
    And I set the field "Field" to "Visibility"
    And I wait until the page is ready
    Then I should see "1 group(s) skipped: visibility is locked once a group has members." in the "Set a value for 2 groups" "dialogue"
    When I set the field "Value" to "Only visible to members"
    And I click on "Set for 1" "button" in the "Set a value for 2 groups" "dialogue"
    And I wait until the page is ready
    Then I should see "1 unsaved change(s) in 1 group(s)"
    And "//select[@aria-label='Visibility, Group B']" "xpath_element" should exist
    And the field with xpath "//select[@aria-label='Visibility, Group B']" matches value "Only visible to members"
    And "//select[@aria-label='Visibility, Group A']" "xpath_element" should not exist

  Scenario: The column menu hides a column and stays open while items are chosen
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0)"
    And I click on "Bulk edit groups" "button"
    And I wait until the page is ready
    And I click on "Columns" "button"
    And I click on "Members" "text" in the "[role='menu'][aria-label='Columns']" "css_element"
    Then "th[data-colkey='members']" "css_element" should not be visible
    And "th[data-colkey='idnumber']" "css_element" should be visible
    And "//*[@role='menuitemcheckbox'][@aria-checked='false'][contains(., 'Members')]" "xpath_element" should be visible
    And "//*[@role='menuitemcheckbox'][@aria-checked='true'][contains(., 'ID number')]" "xpath_element" should be visible

  Scenario: A column set and the default columns are kept across visits
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0)"
    And I click on "Bulk edit groups" "button"
    And I wait until the page is ready
    And "th[data-colkey='visibility']" "css_element" should not be visible
    And I click on "Columns" "button"
    And I click on "Access" "text" in the "[role='menu'][aria-label='Columns']" "css_element"
    Then "th[data-colkey='visibility']" "css_element" should be visible
    And "th[data-colkey='members']" "css_element" should not be visible
    And I reload the page
    And "th[data-colkey='visibility']" "css_element" should be visible
    And "th[data-colkey='members']" "css_element" should not be visible
    And I click on "Columns" "button"
    And I click on "Default columns" "text" in the "[role='menu'][aria-label='Columns']" "css_element"
    And "th[data-colkey='members']" "css_element" should be visible
    And I reload the page
    And "th[data-colkey='members']" "css_element" should be visible
    And "th[data-colkey='visibility']" "css_element" should not be visible

  Scenario: Leaving with unsaved cells is confirmed, and saved work is not
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0),Group B (0)"
    And I click on "Bulk edit groups" "button"
    And I wait until the page is ready
    And I set the field with xpath "//input[@aria-label='Seats, Group A']" to "4"
    And I set the field with xpath "//input[@aria-label='Seats, Group B']" to "4"
    Then I should see "2 unsaved change(s) in 2 group(s)"
    When I click on "Back to groups" "link"
    Then I should see "Unsaved changes"
    When I click on "Leave and discard" "button" in the "Unsaved changes" "dialogue"
    Then I should see "Bulk edit groups"

  Scenario: Once saved, the way back does not ask again
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0)"
    And I click on "Bulk edit groups" "button"
    And I wait until the page is ready
    And I set the field with xpath "//input[@aria-label='Seats, Group A']" to "6"
    And I click on "Save changes" "button"
    Then I should see "Saved 1 changes."
    When I click on "Back to groups" "link"
    Then I should see "Groups"
    And I should not see "Unsaved changes"

  Scenario: A refused value is marked in its cell and stays unsaved
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0)"
    And I click on "Bulk edit groups" "button"
    And I wait until the page is ready
    And I set the field with xpath "//input[@aria-label='Seats, Group A']" to "-3"
    And I click on "Save changes" "button"
    Then I should see "1 change(s) could not be saved."
    And I should see "Value must be greater than or equal to 0" in the "Group A" "table_row"
    And I should see "1 unsaved change(s) in 1 group(s)"

  Scenario: Edit one group's settings through the modal
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0)"
    And I click on "Bulk edit groups" "button"
    And I wait until the page is ready
    And I click on "Edit" "button" in the "Group A" "table_row"
    And I set the field "Group name" to "Group Alpha"
    And I set the field "Group ID number" to "ZED-9"
    And I click on "Save changes" "button" in the "Group settings — Group A" "dialogue"
    Then I should see "Group Alpha"
    And "//tr[contains(., 'Group Alpha')]//input[@data-fieldtype='text'][@value='ZED-9']" "xpath_element" should exist
    And "//tr[contains(., 'Group Alpha')]//input[@value='GA']" "xpath_element" should not exist

  Scenario: The settings modal offers every native group setting
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0)"
    And I click on "Bulk edit groups" "button"
    And I wait until the page is ready
    And I click on "Edit" "button" in the "Group A" "table_row"
    Then I should see "Enrolment key" in the "Group settings — Group A" "dialogue"
    And I should see "Group membership visibility" in the "Group settings — Group A" "dialogue"
    And I should see "Current picture" in the "Group settings — Group A" "dialogue"
    And I should see "New picture" in the "Group settings — Group A" "dialogue"
    When I set the field "Group membership visibility" to "Only visible to members"
    And I click on "Save changes" "button" in the "Group settings — Group A" "dialogue"
    And I click on "Edit" "button" in the "Group A" "table_row"
    Then the field "Group membership visibility" matches value "Only visible to members"

  Scenario: A group that already has members cannot have its visibility changed
    Given the following "users" exist:
      | username | firstname | lastname |
      | student1 | Sam       | Student  |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following "group members" exist:
      | user     | group |
      | student1 | GA    |
    And I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (1),Group B (0)"
    And I click on "Bulk edit groups" "button"
    And I wait until the page is ready
    And I click on "Edit" "button" in the "Group A" "table_row"
    Then I should see "Group membership visibility" in the "Group settings — Group A" "dialogue"
    And "Group membership visibility" "select" should not exist in the "Group settings — Group A" "dialogue"
    # The frozen setting explains itself with the table's popover, which Escape closes before the dialogue.
    When I click on "Why visibility is locked for Group A" "button" in the "Group settings — Group A" "dialogue"
    Then I should see "Locked for Group A: the group has 1 members." in the "[data-region='lockpopover']" "css_element"
    When I press the escape key
    Then "[data-region='lockpopover']" "css_element" should not be visible
    And "Group settings — Group A" "dialogue" should be visible
    When I click on "Cancel" "button" in the "Group settings — Group A" "dialogue"
    And I click on "Edit" "button" in the "Group B" "table_row"
    Then "Group membership visibility" "select" should exist in the "Group settings — Group B" "dialogue"

  Scenario: Rename a group and change a visibility in the table
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0),Group B (0)"
    And I click on "Bulk edit groups" "button"
    And I wait until the page is ready
    And I click on "Columns" "button"
    And I click on "Identity" "text" in the "[role='menu'][aria-label='Columns']" "css_element"
    And I press the escape key
    And I set the field with xpath "//input[@aria-label='Group name, Group A']" to "Group Alpha"
    Then I should see "Was: Group A"
    And I should see "1 unsaved change(s) in 1 group(s)"
    When I click on "Save changes" "button"
    Then I should see "Saved 1 changes."
    And I should not see "Was: Group A"
    When I click on "Columns" "button"
    And I click on "Access" "text" in the "[role='menu'][aria-label='Columns']" "css_element"
    # Showing the enrolment key reads the rows again, which then carry the keys.
    And I wait until the page is ready
    And I press the escape key
    And I set the field with xpath "//select[@aria-label='Visibility, Group B']" to "Only visible to members"
    And I click on "Save changes" "button"
    Then I should see "Saved 1 changes."
    When I reload the page
    Then the field with xpath "//select[@aria-label='Visibility, Group B']" matches value "Only visible to members"
    And "//tr[contains(., 'Group Alpha')]//select[@aria-label='Visibility, Group Alpha']" "xpath_element" should exist

  Scenario: A locked setting explains itself
    Given the following "users" exist:
      | username | firstname | lastname |
      | student1 | Sam       | Student  |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following "group members" exist:
      | user     | group |
      | student1 | GA    |
    And I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (1),Group B (0)"
    And I click on "Bulk edit groups" "button"
    And I wait until the page is ready
    And I click on "Columns" "button"
    And I click on "Access" "text" in the "[role='menu'][aria-label='Columns']" "css_element"
    # Showing the enrolment key reads the rows again, which then carry the keys.
    And I wait until the page is ready
    And I press the escape key
    Then "//select[@aria-label='Visibility, Group A']" "xpath_element" should not exist
    And "//select[@aria-label='Visibility, Group B']" "xpath_element" should exist
    When I click on "Why visibility is locked for Group A" "button"
    Then I should see "Why visibility is locked" in the "[data-region='lockpopover']" "css_element"
    And I should see "Locked for Group A: the group has 1 members." in the "[data-region='lockpopover']" "css_element"
    When I press the escape key
    Then "[data-region='lockpopover']" "css_element" should not be visible

  Scenario: Editing a group with unsaved cells saves them first
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0)"
    And I click on "Bulk edit groups" "button"
    And I wait until the page is ready
    And I click on "Columns" "button"
    And I click on "Identity" "text" in the "[role='menu'][aria-label='Columns']" "css_element"
    And I press the escape key
    And I set the field with xpath "//input[@aria-label='Group name, Group A']" to "Group Alpha"
    And I click on "Edit" "button" in the "Group A" "table_row"
    Then I should see "Unsaved changes in this group"
    When I click on "Back" "button" in the "Unsaved changes in this group" "dialogue"
    Then I should see "1 unsaved change(s) in 1 group(s)"
    When I click on "Edit" "button" in the "Group A" "table_row"
    And I click on "Save and open" "button" in the "Unsaved changes in this group" "dialogue"
    Then I should see "Group settings — Group Alpha"
    And the field "Group name" matches value "Group Alpha"

  Scenario: Search the groups by name, case and accents ignored
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0),Group B (0)"
    And I click on "Bulk edit groups" "button"
    And I wait until the page is ready
    And I click on "Search groups by name" "button"
    And I set the field "Search groups by name" to "gróup b"
    And I wait until the page is ready
    Then "Group B" "table_row" should exist
    And "Group A" "table_row" should not exist
    And I should see "1 group" in the "[data-region='local-groupdist-kit-total']" "css_element"
    # Escape folds the field and keeps the text, which shows as a chip.
    When I press the escape key
    Then I should see "Search: gróup b" in the "[data-region='local-groupdist-kit-chips']" "css_element"
    And "Group A" "table_row" should not exist
    When I click on "Remove filter Search: gróup b" "button"
    And I wait until the page is ready
    Then "Group A" "table_row" should exist
    When I click on "Search groups by name" "button"
    And I set the field "Search groups by name" to "group a"
    And I wait until the page is ready
    And I click on "Clear text" "button"
    And I wait until the page is ready
    Then "Group B" "table_row" should exist

  Scenario: A facet filters the table and its chip removes it
    Given the following "users" exist:
      | username | firstname | lastname |
      | student1 | Sam       | Student  |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following "group members" exist:
      | user     | group |
      | student1 | GA    |
    And I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (1),Group B (0)"
    And I click on "Bulk edit groups" "button"
    And I wait until the page is ready
    And I click on "Filters" "button"
    And I click on "Empty" "button" in the "[role='dialog'][aria-label='Filters']" "css_element"
    And I wait until the page is ready
    # The filter is in force as it is pressed: the panel is still open.
    Then "Clear filters" "button" should be visible
    And "Group B" "table_row" should exist
    And "Group A" "table_row" should not exist
    And I should see "Members: Empty" in the "[data-region='local-groupdist-kit-chips']" "css_element"
    When I click on "Remove filter Members: Empty" "button"
    And I wait until the page is ready
    Then "Group A" "table_row" should exist
    And "Remove filter Members: Empty" "button" should not exist

  Scenario: A heading sorts the table and a second press reverses it
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0),Group B (0)"
    And I click on "Bulk edit groups" "button"
    And I wait until the page is ready
    # Rows, not text: the closed column menu holds "Group Always shown", which contains "Group A".
    Then "Group A" "table_row" should appear before "Group B" "table_row"
    And "th[data-sortkey='group'][aria-sort='ascending']" "css_element" should exist
    When I click on "[data-sortkey='group'] [data-action='sort']" "css_element"
    And I wait until the page is ready
    Then "Group B" "table_row" should appear before "Group A" "table_row"
    And "th[data-sortkey='group'][aria-sort='descending']" "css_element" should exist

  Scenario: The scope switches between the selected groups and every group
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0)"
    And I click on "Bulk edit groups" "button"
    And I wait until the page is ready
    Then I should see "1 group" in the "[data-region='local-groupdist-kit-total']" "css_element"
    And "Group B" "table_row" should not exist
    When I click on "All groups" "button" in the ".local-groupdist-kit-seg" "css_element"
    And I wait until the page is ready
    Then I should see "2 groups" in the "[data-region='local-groupdist-kit-total']" "css_element"
    And "Group B" "table_row" should exist
    When I click on "Selected" "button" in the ".local-groupdist-kit-seg" "css_element"
    And I wait until the page is ready
    Then "Group B" "table_row" should not exist

  Scenario: A long list is paged, and the selection belongs to the page on screen
    Given the following "groups" exist:
      | name    | course | idnumber |
      | Team 1 | C1     | T1       |
      | Team 2 | C1     | T2       |
      | Team 3 | C1     | T3       |
      | Team 4 | C1     | T4       |
      | Team 5 | C1     | T5       |
      | Team 6 | C1     | T6       |
      | Team 7 | C1     | T7       |
      | Team 8 | C1     | T8       |
      | Team 9 | C1     | T9       |
      | Team 10 | C1     | T10       |
      | Team 11 | C1     | T11       |
      | Team 12 | C1     | T12       |
      | Team 13 | C1     | T13       |
      | Team 14 | C1     | T14       |
      | Team 15 | C1     | T15       |
      | Team 16 | C1     | T16       |
      | Team 17 | C1     | T17       |
      | Team 18 | C1     | T18       |
      | Team 19 | C1     | T19       |
      | Team 20 | C1     | T20       |
      | Team 21 | C1     | T21       |
      | Team 22 | C1     | T22       |
      | Team 23 | C1     | T23       |
      | Team 24 | C1     | T24       |
      | Team 25 | C1     | T25       |
      | Team 26 | C1     | T26       |
      | Team 27 | C1     | T27       |
      | Team 28 | C1     | T28       |
      | Team 29 | C1     | T29       |
      | Team 30 | C1     | T30       |
      | Team 31 | C1     | T31       |
      | Team 32 | C1     | T32       |
      | Team 33 | C1     | T33       |
      | Team 34 | C1     | T34       |
      | Team 35 | C1     | T35       |
      | Team 36 | C1     | T36       |
      | Team 37 | C1     | T37       |
      | Team 38 | C1     | T38       |
      | Team 39 | C1     | T39       |
      | Team 40 | C1     | T40       |
      | Team 41 | C1     | T41       |
      | Team 42 | C1     | T42       |
      | Team 43 | C1     | T43       |
      | Team 44 | C1     | T44       |
      | Team 45 | C1     | T45       |
      | Team 46 | C1     | T46       |
      | Team 47 | C1     | T47       |
      | Team 48 | C1     | T48       |
      | Team 49 | C1     | T49       |
      | Team 50 | C1     | T50       |
      | Team 51 | C1     | T51       |
      | Team 52 | C1     | T52       |
      | Team 53 | C1     | T53       |
      | Team 54 | C1     | T54       |
      | Team 55 | C1     | T55       |
      | Team 56 | C1     | T56       |
      | Team 57 | C1     | T57       |
      | Team 58 | C1     | T58       |
      | Team 59 | C1     | T59       |
      | Team 60 | C1     | T60       |
    And I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0)"
    And I click on "Bulk edit groups" "button"
    And I wait until the page is ready
    And I click on "All groups" "button" in the ".local-groupdist-kit-seg" "css_element"
    And I wait until the page is ready
    Then I should see "1-50 of 62"
    And "Team 48" "table_row" should exist
    And "Team 49" "table_row" should not exist
    When I click on "Next page" "button"
    And I wait until the page is ready
    Then I should see "51-62 of 62"
    And "Team 49" "table_row" should exist
    And "Team 60" "table_row" should exist
    And "Team 1" "table_row" should not exist
    When I click on "Select Team 50" "checkbox"
    And I wait until the page is ready
    Then I should see "1 selected on this page" in the "[data-region='dock']" "css_element"
    When I click on "Previous page" "button"
    And I wait until the page is ready
    Then "[data-region='dock']" "css_element" should not be visible
    And "tr.local-groupdist-row-selected" "css_element" should not exist
    When I click on "Next page" "button"
    And I wait until the page is ready
    Then "Team 50" "table_row" should exist
    And the field "Select Team 50" matches value "0"
    And "[data-region='dock']" "css_element" should not be visible
