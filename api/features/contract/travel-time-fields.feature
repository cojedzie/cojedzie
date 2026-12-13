Feature: Travel time fields
  In order to show how long a ride takes
  As the frontend
  I want track stops to carry their travel time when I ask for it

  Background:
    Given the current time is "2026-11-16 12:00" in "Europe/Warsaw"
    And there are stops:
      | id               | name          | variant |
      | brama-wyzynna-01 | Brama Wyżynna | 01      |
      | oliwa-01         | Oliwa         | 01      |
    And line 6 runs through "brama-wyzynna-01, oliwa-01"

  Scenario Outline: Track stops carry no travel time unless asked for
    When I request "/api/v1/test/<endpoint>"
    Then the response status should be 200
    And the response should be a JSON list of 2 items
    And no item should have the field "travelTime"

    Examples:
      | endpoint                           |
      | tracks/6-1/stops                   |
      | tracks/6-1/stops?include=unknown   |
      | tracks/6-1/stops?embed=travel-time |

  Scenario Outline: Track stops asked for with their travel time carry it
    When I request "/api/v1/test/<endpoint>"
    Then the response status should be 200
    And the response should be a JSON list of 2 items
    And every item should have the fields:
      | field      |
      | travelTime |

    Examples:
      | endpoint                                                  |
      | tracks/6-1/stops?include=travel-time                      |
      | track-stops?track=6-1&include=travel-time&date=2026-11-17 |
