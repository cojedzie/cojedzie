Feature: Lines are addressed by a slug
  In order to share timetable links that say which line they are about
  As a passenger
  I want every line to have a slug of its symbol that opens it

  Background:
    Given there are lines:
      | symbol | type |
      | N1     | bus  |
      | 8      | bus  |

  Scenario: A line's slug is its symbol in lowercase
    When I look up line "N1"
    Then I should see line "N1" with the slug "n1"

  Scenario: A line is looked up by its slug
    When I look up line "n1"
    Then I should see line "N1" with the slug "n1"

  Scenario: A line is still looked up by its id
    When I look up line "8"
    Then I should see line "8" with the slug "8"

  Scenario: A renamed line is still looked up by its former slug
    Given the next import renames line "N1" to "N2"
    When I look up line "n1"
    Then I should see line "N2" with the slug "n2"

  Scenario: A former slug taken over as another line's slug names that line
    Given the next import renames line "N1" to "N2"
    And the next import renames line "8" to "N1"
    When I look up line "n1"
    Then I should see line "N1" with the slug "n1"

  Scenario: An unknown slug finds no line
    When I look up line "n2"
    Then the response status should be 404
