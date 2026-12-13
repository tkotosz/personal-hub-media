Feature: Delete and restore an entry
  In order to remove what does not belong, without losing it by mistake
  As the owner, or Claude for me
  I want to move an entry to the bin, and bring it back within 30 days

  Rules:
    - A deleted entry leaves the lists and the search, and is in the bin.
    - An entry in the bin comes back with its fields as they were.
    - An entry not there (or, to restore, not in the bin) is no such entry.

  Background:
    Given the owner has the movie "Paper Rivers", finished

  Scenario: A deleted entry leaves the lists
    When the owner deletes "Paper Rivers"
    Then "Paper Rivers" is in the bin and not in the lists
    And the deletion is announced and sent to search

  Scenario: A deleted entry comes back
    Given the owner deleted "Paper Rivers"
    When the owner restores "Paper Rivers"
    Then "Paper Rivers" is in the lists, finished
    And the restore is announced and sent to search

  Scenario: An entry not in the bin cannot be restored
    When the owner restores "Paper Rivers"
    Then there is no such entry

  Scenario: An entry deleted already cannot be deleted again
    Given the owner deleted "Paper Rivers"
    When the owner deletes "Paper Rivers"
    Then there is no such entry
