Feature: Import an export
  In order to have my whole history from the start
  As the owner
  I want to import the exports of MyAnimeList, Goodreads, IMDb and Steam

  Rules:
    - The entries of an export the hub does not have yet are added, each announced.
    - An entry the hub has (by its id at the source) is left as it is, even when the owner
      changed or deleted it: importing again adds nothing.
    - An entry whose fields are not an entry's is left out, its problem named.
    - A file that is not there, or is no export of that source, imports nothing.

  Background:
    Given the export "media/imports/ratings.csv" has
      | source id   | kind  | title            | status   | rating |
      | imdb:tt0001 | movie | Paper Rivers     | finished | 7      |
      | imdb:tt0002 | movie | Salt and Signals | finished | 9      |
      | imdb:tt0003 | series| Night Ferry      | finished | 6      |

  Scenario: The export's entries are added
    When the owner imports "media/imports/ratings.csv"
    Then 3 entries were read, 3 added and 0 already there
    And the movie "Paper Rivers" is kept, finished once, rated 7 out of 10

  Scenario: Importing again adds nothing
    Given the owner imported "media/imports/ratings.csv"
    When the owner imports "media/imports/ratings.csv"
    Then 3 entries were read, 0 added and 3 already there

  Scenario: An entry the owner changed is left as it is
    Given the owner imported "media/imports/ratings.csv"
    And the owner changed "Paper Rivers" to finished, rated 10
    When the owner imports "media/imports/ratings.csv"
    Then "Paper Rivers" is finished, rated 10 out of 10

  Scenario: An entry the owner deleted is not brought back
    Given the owner imported "media/imports/ratings.csv"
    And the owner deleted "Paper Rivers"
    When the owner imports "media/imports/ratings.csv"
    Then 3 entries were read, 0 added and 3 already there
    And "Paper Rivers" is in the bin and not in the lists

  Scenario: An entry that is not an entry is left out
    Given the export "media/imports/odd.csv" has
      | source id   | kind  | title        | status   | rating |
      | imdb:tt0004 | movie | Quiet Valley | finished | 12     |
      | imdb:tt0005 | movie | Copper Bells | finished | 5      |
    When the owner imports "media/imports/odd.csv"
    Then 2 entries were read, 1 added and 0 already there
    And 1 was left out because of its "rating"

  Scenario: A file that is not there imports nothing
    When the owner imports "media/imports/missing.csv"
    Then there is no such export

  Scenario: A file that is no export imports nothing
    Given the file "media/imports/photo.jpg" is no export
    When the owner imports "media/imports/photo.jpg"
    Then the export is unreadable
