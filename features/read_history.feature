Feature: Read the history
  In order to have things recommended from what I liked
  As Claude, for the owner
  I want the whole history at once, or the part asked for

  Rules:
    - The history lists every entry not in the bin, by kind, then by title.
    - It can be narrowed to kinds, statuses, and a least rating out of 10 (then only rated
      entries are in it).

  Background:
    Given the owner has the movie "Salt and Signals", finished, rated 9
    And the owner has the anime "Hoshi no Umi", dropped
    And the owner has the movie "Paper Rivers", finished, rated 6
    And the owner has the book "Glass Orchards", finished, rated 5 out of 5
    And the owner has the movie "Copper Bells", want to
    And the owner deleted "Copper Bells"

  Scenario: Everything not in the bin, by kind and title
    When Claude reads the history
    Then the history is "Hoshi no Umi", "Glass Orchards", "Paper Rivers", "Salt and Signals"

  Scenario: Only what the owner rated 8 or more
    When Claude reads the history of entries rated at least 8
    Then the history is "Glass Orchards", "Salt and Signals"

  Scenario: Only the dropped anime
    When Claude reads the history of dropped anime
    Then the history is "Hoshi no Umi"
