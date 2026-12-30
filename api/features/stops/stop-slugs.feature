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

  Scenario: A renamed stop is still looked up by its former slug
    Given the next import renames stops:
      | id   | name     | variant |
      | 1001 | Kartuska | 02      |
    When I look up stop "lostowice-swietokrzyska-02"
    Then I should see stop "1001" with the slug "kartuska-02"

  Scenario: A stop renamed twice keeps both of its former slugs
    Given the next import renames stops:
      | id   | name     | variant |
      | 1001 | Kartuska | 02      |
    And the next import renames stops:
      | id   | name    | variant |
      | 1001 | Siedlce | 02      |
    When I look up stop "lostowice-swietokrzyska-02"
    Then I should see stop "1001" with the slug "siedlce-02"
    When I look up stop "kartuska-02"
    Then I should see stop "1001" with the slug "siedlce-02"

  Scenario: A former slug taken over as another stop's slug names that stop
    Given the next import renames stops:
      | id   | name     | variant |
      | 1001 | Kartuska | 02      |
    And the next import renames stops:
      | id   | name                    | variant |
      | 1002 | Łostowice Świętokrzyska | 02      |
    When I look up stop "lostowice-swietokrzyska-02"
    Then I should see stop "1002" with the slug "lostowice-swietokrzyska-02"
    When I look up stop "brama-wyzynna"
    Then I should see stop "1002" with the slug "lostowice-swietokrzyska-02"

  Scenario: A former slug names the stop that had it last
    Given the next import renames stops:
      | id   | name     | variant |
      | 1001 | Kartuska | 02      |
    And the next import renames stops:
      | id   | name                    | variant |
      | 1002 | Łostowice Świętokrzyska | 02      |
    And the next import renames stops:
      | id   | name  | variant |
      | 1002 | Oliwa | 01      |
    When I look up stop "lostowice-swietokrzyska-02"
    Then I should see stop "1002" with the slug "oliwa-01"

  Scenario: A former slug wins over an id that looks the same
    Given there are stops:
      | id          | name  | variant |
      | kartuska-02 | Oliwa | 01      |
    And the next import renames stops:
      | id   | name     | variant |
      | 1001 | Kartuska | 02      |
    And the next import renames stops:
      | id   | name    | variant |
      | 1001 | Siedlce | 02      |
    When I look up stop "kartuska-02"
    Then I should see stop "1001" with the slug "siedlce-02"

  Scenario: An unknown slug finds no stop
    When I look up stop "brama-oliwska"
    Then the response status should be 404
