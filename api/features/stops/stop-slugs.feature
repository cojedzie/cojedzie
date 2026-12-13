Feature: Stops are addressed by a slug
  In order to share timetable links that say which stop they are about
  As a passenger
  I want every stop to have a slug of its name and variant that opens it

  Background:
    Given there are stops:
      | id   | name                    | variant |
      | 1001 | Łostowice Świętokrzyska | 02      |
      | 1002 | Brama Wyżynna           |         |

  Scenario: A stop's slug is its name and variant
    When I look up stop "1001"
    Then I should see stop "1001" with the slug "lostowice-swietokrzyska-02"

  Scenario: A stop is looked up by its slug
    When I look up stop "lostowice-swietokrzyska-02"
    Then I should see stop "1001" with the slug "lostowice-swietokrzyska-02"

  Scenario: A stop is still looked up by its id
    When I look up stop "1002"
    Then I should see stop "1002" with the slug "brama-wyzynna"

  Scenario: A slug wins over an id that looks the same
    Given there are stops:
      | id            | name  | variant |
      | brama-wyzynna | Oliwa | 01      |
    When I look up stop "brama-wyzynna"
    Then I should see stop "1002" with the slug "brama-wyzynna"

  Scenario: An unknown slug finds no stop
    When I look up stop "brama-oliwska"
    Then the response status should be 404
