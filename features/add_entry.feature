Feature: Add an entry
  In order to keep what I watched, read and played (and what I want to)
  As the owner, or Claude for me
  I want to add an entry by hand

  Rules:
    - An entry has a kind, a status and at least one title (Hungarian, English or original).
    - A rating is out of 10, or out of 5 when said so; its score is 1 up to the scale.
    - A date is a year, a month or a day (2024, 2024-03, 2024-03-15).
    - A finished entry was finished once unless said otherwise; any other none.
    - An entry added is announced, and sent to the search service.
    - Anything wrong is refused, every problem named, and nothing is kept.

  Scenario: An entry is kept and announced
    When the owner adds the anime "Hoshi no Umi", finished, rated 9
    Then the anime "Hoshi no Umi" is kept, finished once, rated 9 out of 10
    And it is announced and sent to search

  Scenario: An entry without a title is refused
    When the owner adds a movie without a title
    Then the entry is refused for "titles"
    And nothing is kept

  Scenario Outline: A rating outside its scale is refused
    When the owner adds the book "Glass Orchards", finished, rated <score> out of <scale>
    Then the entry is refused for "rating"

    Examples:
      | score | scale |
      | 11    | 10    |
      | 6     | 5     |
      | 0     | 10    |
      | 7     | 7     |

  Scenario: Four stars out of five is eight out of ten
    When the owner adds the book "Glass Orchards", finished, rated 4 out of 5
    Then the book "Glass Orchards" is kept, finished once, rated 8 out of 10

  Scenario: A date that is no year, month or day is refused
    When the owner adds the game "Lanterns" finished on "2024-13"
    Then the entry is refused for "finishedOn"

  Scenario: An entry not finished was finished no times
    When the owner adds the series "Night Ferry", want to
    Then the series "Night Ferry" is kept, finished 0 times

  Scenario: Two taps on planning create one movie
    When the owner plans IMDb movie "tt90001"
    And the owner plans IMDb movie "tt90001"
    Then it is announced and sent to search
