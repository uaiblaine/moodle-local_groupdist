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

  Scenario: Mass apply seats, save, and verify persistence
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0),Group B (0)"
    And I click on "Bulk edit groups" "button"
    Then I should see "Bulk actions"
    When I set the field "local-groupdist-massvalue" to "9"
    And I click on "Apply to all" "button"
    And I click on "Save changes" "button"
    Then I should see "Saved 2 changes."
    When I am on the "Course 1" "groups" page
    And I set the field "Groups" to "Group A (0),Group B (0)"
    And I click on "Bulk edit groups" "button"
    Then "//tr[contains(., 'Group A')]//input[@data-fieldtype='number'][@value='9']" "xpath_element" should exist
    And "//tr[contains(., 'Group B')]//input[@data-fieldtype='number'][@value='9']" "xpath_element" should exist

  Scenario: The column menu hides a column and stays open while items are chosen
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0)"
    And I click on "Bulk edit groups" "button"
    And I click on "Columns" "button"
    And I click on "Members" "text" in the "[data-region='columnmenu']" "css_element"
    Then "th[data-colkey='members']" "css_element" should not be visible
    And "th[data-colkey='idnumber']" "css_element" should be visible
    And "[data-region='columnmenu'] [data-colkey='members'][aria-checked='false']" "css_element" should be visible
    And "[data-region='columnmenu'] [data-colkey='idnumber'][aria-checked='true']" "css_element" should be visible

  Scenario: A column set and the default columns are kept across visits
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0)"
    And I click on "Bulk edit groups" "button"
    And "th[data-colkey='visibility']" "css_element" should not be visible
    And I click on "Columns" "button"
    And I click on "Access" "text" in the "[data-region='columnmenu']" "css_element"
    Then "th[data-colkey='visibility']" "css_element" should be visible
    And "th[data-colkey='members']" "css_element" should not be visible
    And I reload the page
    And "th[data-colkey='visibility']" "css_element" should be visible
    And "th[data-colkey='members']" "css_element" should not be visible
    And I click on "Columns" "button"
    And I click on "Default columns" "text" in the "[data-region='columnmenu']" "css_element"
    And "th[data-colkey='members']" "css_element" should be visible
    And I reload the page
    And "th[data-colkey='members']" "css_element" should be visible
    And "th[data-colkey='visibility']" "css_element" should not be visible

  Scenario: Leaving with unsaved cells is confirmed, and saved work is not
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0),Group B (0)"
    And I click on "Bulk edit groups" "button"
    And I set the field "local-groupdist-massvalue" to "4"
    And I click on "Apply to all" "button"
    Then I should see "2 group(s) with unsaved changes"
    When I click on "Back to groups" "link"
    Then I should see "Unsaved changes"
    When I click on "Leave and discard" "button" in the "Unsaved changes" "dialogue"
    Then I should see "Bulk edit groups"

  Scenario: Once saved, the way back does not ask again
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0)"
    And I click on "Bulk edit groups" "button"
    And I set the field "local-groupdist-massvalue" to "6"
    And I click on "Apply to all" "button"
    And I click on "Save changes" "button"
    Then I should see "Saved 1 changes."
    When I click on "Back to groups" "link"
    Then I should see "Groups"
    And I should not see "Unsaved changes"

  Scenario: A refused value is marked in its cell and stays unsaved
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0)"
    And I click on "Bulk edit groups" "button"
    And I set the field "local-groupdist-massvalue" to "-3"
    And I click on "Apply to all" "button"
    And I click on "Save changes" "button"
    Then I should see "1 change(s) could not be saved."
    And I should see "Value must be greater than or equal to 0" in the "Group A" "table_row"
    And I should see "1 group(s) with unsaved changes"

  Scenario: Edit one group's settings through the modal
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0)"
    And I click on "Bulk edit groups" "button"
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
    And I click on "Edit" "button" in the "Group A" "table_row"
    Then I should see "Group membership visibility" in the "Group settings — Group A" "dialogue"
    And "Group membership visibility" "select" should not exist in the "Group settings — Group A" "dialogue"
    When I click on "Cancel" "button" in the "Group settings — Group A" "dialogue"
    And I click on "Edit" "button" in the "Group B" "table_row"
    Then "Group membership visibility" "select" should exist in the "Group settings — Group B" "dialogue"

  Scenario: Rename a group and change a visibility in the table
    Given I am on the "Course 1" "groups" page logged in as "teacher1"
    When I set the field "Groups" to "Group A (0),Group B (0)"
    And I click on "Bulk edit groups" "button"
    And I click on "Columns" "button"
    And I click on "Identity" "text" in the "[data-region='columnmenu']" "css_element"
    And I press the escape key
    And I set the field with xpath "//input[@aria-label='Group name, Group A']" to "Group Alpha"
    Then I should see "Was: Group A"
    And I should see "1 group(s) with unsaved changes"
    When I click on "Save changes" "button"
    Then I should see "Saved 1 changes."
    And I should not see "Was: Group A"
    When I click on "Columns" "button"
    And I click on "Access" "text" in the "[data-region='columnmenu']" "css_element"
    # Showing the enrolment key reloads the page, which loads the keys.
    And I wait until the page is ready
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
    And I click on "Columns" "button"
    And I click on "Access" "text" in the "[data-region='columnmenu']" "css_element"
    # Showing the enrolment key reloads the page, which loads the keys.
    And I wait until the page is ready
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
    And I click on "Columns" "button"
    And I click on "Identity" "text" in the "[data-region='columnmenu']" "css_element"
    And I press the escape key
    And I set the field with xpath "//input[@aria-label='Group name, Group A']" to "Group Alpha"
    And I click on "Edit" "button" in the "Group A" "table_row"
    Then I should see "Unsaved changes in this group"
    When I click on "Back" "button" in the "Unsaved changes in this group" "dialogue"
    Then I should see "1 group(s) with unsaved changes"
    When I click on "Edit" "button" in the "Group A" "table_row"
    And I click on "Save and open" "button" in the "Unsaved changes in this group" "dialogue"
    Then I should see "Group settings — Group Alpha"
    And the field "Group name" matches value "Group Alpha"
