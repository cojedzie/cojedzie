Feature: Travel times
  In order to know how long a ride takes before I pick a run
  As a passenger
  I want to see how long a line's vehicles take from its first stop to each of its stops on the day I look at

  Background:
    Given the current time is "2026-11-16 12:00" in "Europe/Warsaw"
    And there are stops:
      | id               | name          | variant |
      | brama-wyzynna-01 | Brama Wyżynna | 01      |
      | brama-oliwska-01 | Brama Oliwska | 01      |
      | oliwa-01         | Oliwa         | 01      |
    And line 6 runs through "brama-wyzynna-01, brama-oliwska-01, oliwa-01"

  Scenario: Travel times are the median over the day's trips, which take different times
    Given trips of line 6 on "2026-11-16" call at:
      | brama-wyzynna-01 | brama-oliwska-01 | oliwa-01 |
      | 06:00            | 06:04            | 06:10    |
      | 07:00            | 07:06            | 07:14    |
      | 08:00            | 08:05            | 08:12    |
    When I list the stops of line 6 with travel times
    Then I should see travel times:
      | stop             | travel time |
      | brama-wyzynna-01 | 0           |
      | brama-oliwska-01 | 300         |
      | oliwa-01         | 720         |

  Scenario: Travel times follow the day asked for
    Given trips of line 6 on "2026-11-16" call at:
      | brama-wyzynna-01 | brama-oliwska-01 | oliwa-01 |
      | 07:00            | 07:06            | 07:14    |
    And trips of line 6 on "2026-11-22" call at:
      | brama-wyzynna-01 | brama-oliwska-01 | oliwa-01 |
      | 07:00            | 07:03            | 07:07    |
    When I list the stops of line 6 with travel times on "2026-11-22"
    Then I should see travel times:
      | stop             | travel time |
      | brama-wyzynna-01 | 0           |
      | brama-oliwska-01 | 180         |
      | oliwa-01         | 420         |

  Scenario: A day without trips of the track has no travel times
    Given trips of line 6 on "2026-11-16" call at:
      | brama-wyzynna-01 | brama-oliwska-01 | oliwa-01 |
      | 07:00            | 07:06            | 07:14    |
    When I list the stops of line 6 with travel times on "2026-11-17"
    Then I should see travel times:
      | stop             | travel time |
      | brama-wyzynna-01 |             |
      | brama-oliwska-01 |             |
      | oliwa-01         |             |
