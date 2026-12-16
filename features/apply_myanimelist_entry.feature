Feature: Follow MyAnimeList
  In order to keep my anime and manga list on MyAnimeList and still have all of it in the hub
  As the owner
  I want every entry I change on MyAnimeList applied to the hub

  Rules:
    - An entry the hub lacks is added with what MyAnimeList gives, the English title included.
    - MyAnimeList owns the status, the score, the progress, the start and finish dates and the
      times finished. When MyAnimeList's differ, the hub's entry gets them, announced as any
      change.
    - The titles, the kind, the format, the note and the links stay the owner's once the entry is
      in the hub.
    - A score of 0 is MyAnimeList's "not rated": it leaves the hub's rating as it is.
    - An entry in the bin is never touched, nor brought back.
    - Applying the same entry again changes nothing.

  Background:
    Given MyAnimeList listed
      | kind  | id    | title        | english title | media type | status   | score | progress | total |
      | anime | 90001 | Hoshi no Umi | Sea of Stars  | tv         | watching | 0     | 3        | 12    |

  Scenario: An entry the hub lacks is added
    When MyAnimeList lists
      | kind  | id    | title          | english title   | media type  | status    | score | progress | total | start date | finish date | times again |
      | manga | 70001 | Kaze no Tegami | Letters of Wind | light_novel | completed | 9     | 40       | 40    | 2025-01-10 | 2025-03-02  | 1           |
    Then the entry was added
    And the entry "Letters of Wind" has
      | kind           | manga                               |
      | original title | Kaze no Tegami                      |
      | English title  | Letters of Wind                     |
      | format         | Light Novel                         |
      | status         | finished                            |
      | rating         | 9 out of 10                         |
      | progress       | 40/40 chapters                      |
      | started        | 2025-01-10                          |
      | finished       | 2025-03-02                          |
      | times finished | 2                                   |
      | source id      | myanimelist-manga:70001             |
      | link           | https://myanimelist.net/manga/70001 |

  Scenario: What MyAnimeList owns follows it, the rest stays the owner's
    Given the owner changed the note of "Sea of Stars" to "With friends", its format to "Series" and its English title to "Star Sea"
    When MyAnimeList lists
      | kind  | id    | title        | english title | media type | status    | score | progress | total | start date | finish date |
      | anime | 90001 | Hoshi no Umi | Sea of Stars  | tv         | completed | 8     | 12       | 12    | 2026-10-01 | 2026-12-10  |
    Then the entry was updated
    And the change of "Star Sea" is announced and sent to search
    And the entry "Star Sea" has
      | kind           | anime                               |
      | original title | Hoshi no Umi                        |
      | English title  | Star Sea                            |
      | format         | Series                              |
      | note           | With friends                        |
      | status         | finished                            |
      | rating         | 8 out of 10                         |
      | progress       | 12/12 episodes                      |
      | started        | 2026-10-01                          |
      | finished       | 2026-12-10                          |
      | times finished | 1                                   |
      | link           | https://myanimelist.net/anime/90001 |

  Scenario: A score of 0 leaves the hub's rating
    Given the owner changed "Sea of Stars" to in progress, rated 6
    When MyAnimeList lists
      | kind  | id    | title        | english title | media type | status   | score | progress | total |
      | anime | 90001 | Hoshi no Umi | Sea of Stars  | tv         | watching | 0     | 5        | 12    |
    Then the entry was updated
    And the entry "Sea of Stars" has
      | status   | in progress   |
      | rating   | 6 out of 10   |
      | progress | 5/12 episodes |

  Scenario: An entry in the bin is never touched
    Given the owner deleted "Sea of Stars"
    When MyAnimeList lists
      | kind  | id    | title        | english title | media type | status    | score | progress | total |
      | anime | 90001 | Hoshi no Umi | Sea of Stars  | tv         | completed | 9     | 12       | 12    |
    Then the entry was left in the bin
    And "Sea of Stars" is in the bin and not in the lists
    And the entry "Sea of Stars" has
      | status   | in progress   |
      | rating   | none          |
      | progress | 3/12 episodes |

  Scenario: Applying the same entry again changes nothing
    When MyAnimeList lists
      | kind  | id    | title        | english title | media type | status   | score | progress | total |
      | anime | 90001 | Hoshi no Umi | Sea of Stars  | tv         | watching | 0     | 3        | 12    |
    Then the entry was left as it was
    And no change was announced

  Scenario: A value MyAnimeList never gives is refused
    When MyAnimeList lists
      | kind  | id    | title       | status   | score |
      | anime | 90002 | Kumo no Oto | watching | 11    |
    Then the entry is refused for "score"
