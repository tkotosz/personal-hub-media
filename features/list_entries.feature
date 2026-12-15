Feature: List entries
  In order to see how much I finished this year
  As the owner, on the admin app
  I want the entries I finished since a day, and how many they are

  Rules:
    - Entries can be narrowed to the ones finished on or after a day; the count is of those.
    - An entry finished in a year or a month (with no day) counts from that year's or month's
      first day.
    - Entries with no finish date are left out.
    - The day is YYYY-MM-DD; anything else is refused.

  Background:
    Given the owner has the movie "Salt and Signals", finished on 2026-03-14
    And the owner has the movie "Paper Rivers", finished in 2026-01
    And the owner has the movie "Copper Bells", finished in 2026
    And the owner has the movie "Glass Orchards", finished on 2025-12-31
    And the owner has the movie "Lanterns", finished
    And the owner has the book "Autumn Tide", finished on 2026-02-01

  Scenario: The movies finished this year
    When the owner lists the movies finished from 2026-01-01
    Then the list is "Copper Bells", "Paper Rivers", "Salt and Signals", 3 in all

  Scenario: A month finished counts from its first day
    When the owner lists the movies finished from 2026-01-02
    Then the list is "Salt and Signals", 1 in all

  Scenario: A day that is no day is refused
    When the owner lists the movies finished from 2026-13-01
    Then the list is refused for "finishedFrom"
