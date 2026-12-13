Feature: Change an entry
  In order to keep my history right
  As the owner, or Claude for me
  I want to change some fields of an entry

  Rules:
    - Only the fields given change; a field given as nothing is cleared.
    - The entry as changed is checked as a whole: a change that leaves no title is refused.
    - An entry in the bin, or one that is not there, cannot be changed.
    - A change is announced, and the search service gets the entry as changed.

  Background:
    Given the owner has the anime "Hoshi no Umi", in progress, noted "slow start"

  Scenario: Only the fields given change
    When the owner changes "Hoshi no Umi" to finished, rated 8
    Then "Hoshi no Umi" is finished, rated 8 out of 10, noted "slow start"
    And the change is announced and sent to search

  Scenario: A field given as nothing is cleared
    When the owner clears the note of "Hoshi no Umi"
    Then "Hoshi no Umi" has no note

  Scenario: A change that leaves no title is refused
    When the owner clears the original title of "Hoshi no Umi"
    Then the entry is refused for "titles"
    And "Hoshi no Umi" is in progress, noted "slow start"

  Scenario: An entry in the bin cannot be changed
    Given the owner deleted "Hoshi no Umi"
    When the owner changes "Hoshi no Umi" to finished, rated 8
    Then there is no such entry

  Scenario: An entry that is not there cannot be changed
    When the owner changes an entry that is not there
    Then there is no such entry
