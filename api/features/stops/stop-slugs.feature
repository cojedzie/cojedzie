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
