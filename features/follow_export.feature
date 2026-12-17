Feature: Follow IMDb
  In order to keep rating on IMDb and still have every rating in the hub
  As the owner
  I want the hub to follow the exports of my IMDb ratings and watchlist

  Rules:
    - A title the hub lacks is added, as an import adds it: rated, it is finished; on the
      watchlist, it is wanted.
    - IMDb owns two things of a rated title: its score and the day it was rated. When IMDb's
      differ, the hub's entry gets them, announced as any change; everything else stays the
      owner's.
    - A rated title the owner still wants to watch becomes finished, once: a rating means it was
      watched.
    - A title on the watchlist that the hub has is left as it is.
    - An entry in the bin is never touched, nor brought back.
    - A title gone from IMDb (a rating deleted, a title taken off the watchlist) stays in the hub;
      it is only counted.
    - Following the same export again changes nothing.

  Background:
    Given the export "media/imports/ratings-november.csv" has
      | source id   | kind  | title            | status   | rating | rated on   |
      | imdb:tt0001 | movie | Paper Rivers     | finished | 7      | 2026-11-01 |
      | imdb:tt0002 | movie | Salt and Signals | finished | 9      | 2026-11-02 |
    And the owner imported "media/imports/ratings-november.csv"

  Scenario: A new rating is added and a changed one followed
    Given the export "media/imports/ratings-december.csv" has
      | source id   | kind   | title            | status   | rating | rated on   |
      | imdb:tt0001 | movie  | Paper Rivers     | finished | 8      | 2026-12-01 |
      | imdb:tt0002 | movie  | Salt and Signals | finished | 9      | 2026-11-02 |
      | imdb:tt0003 | series | Night Ferry      | finished | 6      | 2026-12-03 |
    When the hub follows IMDb's ratings in "media/imports/ratings-december.csv"
    Then 3 entries were read: 1 added, 1 updated, 1 already there, 0 gone from IMDb
    And "Paper Rivers" is rated 8 out of 10 on 2026-12-01
    And the change of "Paper Rivers" is announced and sent to search
    And the series "Night Ferry" is kept, finished once, rated 6 out of 10

  Scenario: Only the score and the day rated are IMDb's
    Given the owner changed "Paper Rivers" to dropped, rated 5
    And the export "media/imports/ratings-december.csv" has
      | source id   | kind  | title            | status   | rating | rated on   |
      | imdb:tt0001 | movie | Paper Rivers     | finished | 8      | 2026-12-01 |
      | imdb:tt0002 | movie | Salt and Signals | finished | 9      | 2026-11-02 |
    When the hub follows IMDb's ratings in "media/imports/ratings-december.csv"
    Then "Paper Rivers" is dropped, rated 8 out of 10
    And "Paper Rivers" is rated 8 out of 10 on 2026-12-01

  Scenario: A wanted title rated on IMDb becomes finished
    Given the export "media/imports/watchlist.csv" has
      | source id   | kind  | title        | status  | rating |
      | imdb:tt0004 | movie | Copper Bells | want to |        |
    And the owner imported "media/imports/watchlist.csv"
    And the export "media/imports/ratings-december.csv" has
      | source id   | kind  | title            | status   | rating | rated on   |
      | imdb:tt0001 | movie | Paper Rivers     | finished | 7      | 2026-11-01 |
      | imdb:tt0002 | movie | Salt and Signals | finished | 9      | 2026-11-02 |
      | imdb:tt0004 | movie | Copper Bells     | finished | 8      | 2026-12-05 |
    When the hub follows IMDb's ratings in "media/imports/ratings-december.csv"
    Then 3 entries were read: 0 added, 1 updated, 2 already there, 0 gone from IMDb
    And the movie "Copper Bells" is kept, finished once, rated 8 out of 10
    And "Copper Bells" is rated 8 out of 10 on 2026-12-05

  Scenario: The watchlist adds what the hub lacks and leaves what it has
    Given the export "media/imports/watchlist.csv" has
      | source id   | kind  | title            | status  | rating |
      | imdb:tt0002 | movie | Salt and Signals | want to |        |
      | imdb:tt0005 | movie | Lantern Bay      | want to |        |
    When the hub follows IMDb's watchlist in "media/imports/watchlist.csv"
    Then 2 entries were read: 1 added, 0 updated, 1 already there, 0 gone from IMDb
    And "Salt and Signals" is finished, rated 9 out of 10
    And "Lantern Bay" is want to

  Scenario: An entry in the bin is never touched
    Given the owner deleted "Paper Rivers"
    And the export "media/imports/ratings-december.csv" has
      | source id   | kind  | title            | status   | rating | rated on   |
      | imdb:tt0001 | movie | Paper Rivers     | finished | 8      | 2026-12-01 |
      | imdb:tt0002 | movie | Salt and Signals | finished | 9      | 2026-11-02 |
    When the hub follows IMDb's ratings in "media/imports/ratings-december.csv"
    Then 2 entries were read: 0 added, 0 updated, 2 already there, 0 gone from IMDb
    And "Paper Rivers" is in the bin and not in the lists
    And "Paper Rivers" is rated 7 out of 10 on 2026-11-01

  Scenario: A rating gone from IMDb is kept and counted
    Given the owner deleted "Salt and Signals"
    And the export "media/imports/ratings-december.csv" has
      | source id   | kind   | title       | status   | rating | rated on   |
      | imdb:tt0003 | series | Night Ferry | finished | 6      | 2026-12-03 |
    When the hub follows IMDb's ratings in "media/imports/ratings-december.csv"
    Then 1 entry was read: 1 added, 0 updated, 0 already there, 1 gone from IMDb
    And "Paper Rivers" is finished, rated 7 out of 10

  Scenario: A title taken off the watchlist is kept and counted
    Given the export "media/imports/watchlist-november.csv" has
      | source id   | kind  | title        | status  | rating |
      | imdb:tt0004 | movie | Copper Bells | want to |        |
      | imdb:tt0005 | movie | Lantern Bay  | want to |        |
    And the owner imported "media/imports/watchlist-november.csv"
    And the export "media/imports/watchlist-december.csv" has
      | source id   | kind  | title       | status  | rating |
      | imdb:tt0005 | movie | Lantern Bay | want to |        |
    When the hub follows IMDb's watchlist in "media/imports/watchlist-december.csv"
    Then 1 entry was read: 0 added, 0 updated, 1 already there, 1 gone from IMDb
    And "Copper Bells" is want to

  Scenario: Following the same export again changes nothing
    Given the export "media/imports/ratings-december.csv" has
      | source id   | kind   | title            | status   | rating | rated on   |
      | imdb:tt0001 | movie  | Paper Rivers     | finished | 8      | 2026-12-01 |
      | imdb:tt0002 | movie  | Salt and Signals | finished | 9      | 2026-11-02 |
      | imdb:tt0003 | series | Night Ferry      | finished | 6      | 2026-12-03 |
    And the hub followed IMDb's ratings in "media/imports/ratings-december.csv"
    When the hub follows IMDb's ratings in "media/imports/ratings-december.csv"
    Then 3 entries were read: 0 added, 0 updated, 3 already there, 0 gone from IMDb

  Scenario: Planning a movie already imported leaves its rating and title alone
    When the owner plans IMDb movie "tt0001"
    Then "Paper Rivers" is rated 7 out of 10 on 2026-11-01
    And the movie "Paper Rivers" is kept, finished once, rated 7 out of 10

  Scenario: A rating after planning updates the same movie
    Given the owner plans IMDb movie "tt0004"
    And the export "media/imports/ratings-next.csv" has
      | source id   | kind  | title | status   | rating | rated on   |
      | imdb:tt0004 | movie | Moon  | finished | 8      | 2026-12-05 |
    When the hub follows IMDb's ratings in "media/imports/ratings-next.csv"
    Then "New Moon" is rated 8 out of 10 on 2026-12-05
