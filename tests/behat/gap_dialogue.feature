@qtype @qtype_clozemix @javascript
Feature: Insert and edit gaps with the source editor dialogue
  As a teacher
  In order to write Cloze mix questions without learning the syntax
  I need to insert and edit gaps through a form in the source editor

  Background:
    Given the following "users" exist:
      | username |
      | teacher  |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | C1     | editingteacher |
    And I am on the "Course 1" "core_question > course question bank" page logged in as teacher
    And I press "Create a new question ..."
    And I set the field "Cloze mix" to "1"
    And I click on "Add" "button" in the "Choose a question type to add" "dialogue"
    And I set the field "Question name" to "clozemix-gap"

  Scenario: Insert a new gap from the dialogue
    Given I set the field "Question text" to "is the capital of France."
    When I press "Cloze source editor (CodeMirror)"
    Then "Insert gap" "button" should be visible
    And I press "Insert gap"
    And I should see "Insert gap" in the ".modal-title" "css_element"
    And I click on "Insert" "button" in the "Insert gap" "dialogue"
    And I should see "Enter at least one answer." in the "Insert gap" "dialogue"
    And I set the field "Answer 1" in the "Insert gap" "dialogue" to "Paris"
    And I set the field "Answer 2" in the "Insert gap" "dialogue" to "Berlin"
    And I should see "{Paris | Berlin}" in the "[data-region='preview']" "css_element"
    And I click on "Insert" "button" in the "Insert gap" "dialogue"
    And I should see "{Paris | Berlin}" in the ".codemirror-cloze-editor" "css_element"
    And I press "id_submitbutton"
    And I should see "clozemix-gap" in the "categoryquestions" "table"

  Scenario: Edit an existing gap from the dialogue
    Given I set the field "Question text" to "{Paris | Berlin}"
    When I press "Cloze source editor (CodeMirror)"
    # The source view opens with the cursor before "<p>{"; move it inside the braces.
    And I press the right key
    And I press the right key
    And I press the right key
    And I press the right key
    Then "Edit gap" "button" should be visible
    And I press "Edit gap"
    And I should see "Edit gap" in the ".modal-title" "css_element"
    And the field "Answer 1" in the "Edit gap" "dialogue" matches value "Paris"
    And the field "Answer 2" in the "Edit gap" "dialogue" matches value "Berlin"
    And I set the field "Type" in the "Edit gap" "dialogue" to "Multiple response (checkboxes)"
    And I should see "{checkboxes: =Paris | Berlin}" in the "[data-region='preview']" "css_element"
    And I click on "Update" "button" in the "Edit gap" "dialogue"
    And I should see "{checkboxes: =Paris | Berlin}" in the ".codemirror-cloze-editor" "css_element"
    And I press "id_submitbutton"
    And I should see "clozemix-gap" in the "categoryquestions" "table"

  Scenario: Set a gap width and placeholder text from the dialogue
    Given I set the field "Question text" to "Pi to two decimal places is"
    When I press "Cloze source editor (CodeMirror)"
    And I press "Insert gap"
    And I set the field "Type" in the "Insert gap" "dialogue" to "Numerical"
    And I set the field "Answer 1" in the "Insert gap" "dialogue" to "3.14"
    And I set the field "Gap width" in the "Insert gap" "dialogue" to "6"
    And I set the field "Placeholder text" in the "Insert gap" "dialogue" to "2 decimal places"
    Then I should see "{size 6 placeholder \"2 decimal places\": 3.14}" in the "[data-region='preview']" "css_element"
    And I click on "Insert" "button" in the "Insert gap" "dialogue"
    And I press "id_submitbutton"
    And I choose "Preview" action for "clozemix-gap" in the question bank
    And the "placeholder" attribute of ".que input[type=text]" "css_element" should contain "2 decimal places"
    And the "size" attribute of ".que input[type=text]" "css_element" should contain "6"
