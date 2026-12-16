@mod @mod_sociogram
Feature: Students fill in the sociogram and the teacher sees who has finished
  In order to get a social overview of my class
  As a teacher
  I need students to answer the questions about their classmates

  Background:
    Given the following "courses" exist:
      | fullname | shortname | groupmode |
      | Course 1 | C1        | 1         |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Teacher   | One      |
      | student1 | Anna      | Smith    |
      | student2 | Bram      | Jones    |
      | student3 | Cem       | Brown    |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | student3 | C1     | student        |
    And the following "groups" exist:
      | name | course | idnumber |
      | 1A   | C1     | G1       |
    And the following "group members" exist:
      | user     | group |
      | student1 | G1    |
      | student2 | G1    |
      | student3 | G1    |
    And the following "activities" exist:
      | activity  | name          | course | idnumber   | groupmode |
      | sociogram | Our classroom | C1     | sociogram1 | 1         |

  @javascript
  Scenario: A student answers and the teacher sees the progress
    Given I am on the "Our classroom" "sociogram activity" page logged in as "student1"
    When I set the field "1. Who do you like to work with?" to "Bram Jones"
    And I press "Save my answers"
    Then I should see "Thank you, your answers have been saved."
    And I log out
    And I am on the "Our classroom" "sociogram activity" page logged in as "teacher1"
    And I should see "Anna Smith" in the ".sociogram-done" "css_element"
    And I should see "Bram Jones" in the ".sociogram-todo" "css_element"

  @javascript @accessibility
  Scenario: The teacher looks at the social overview and the seating plan
    Given I am on the "Our classroom" "sociogram activity" page logged in as "student1"
    And I set the field "1. Who do you like to work with?" to "Bram Jones"
    And I press "Save my answers"
    And I log out
    When I am on the "Our classroom" "sociogram activity" page logged in as "teacher1"
    And I press "View the social overview"
    Then I should see "Summary"
    And I click on "Network" "link"
    And ".sociogram-legendpanel" "css_element" should exist
    And ".sociogram-svg" "css_element" should exist
    And the page should meet accessibility standards
    And I click on "Make a seating plan" "link_or_button"
    And I should see "Calculate best seating"
    And the page should meet accessibility standards
