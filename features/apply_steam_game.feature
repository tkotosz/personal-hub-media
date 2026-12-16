Feature: Follow Steam
  In order to have every game I bought and played on Steam in the hub, with how long I played it
  As the owner
  I want every game that is new on Steam, or played more, applied to the hub

  Rules:
    - A game the hub lacks is added: one never played as wanted, a played one as in progress, its
      playtime and the day it was last played as its progress.
    - Steam owns only the progress. When the playtime differs from what the hub knew, the
      progress follows Steam, announced as any change.
    - A wanted game played more than the hub knew becomes in progress. Finished, dropped and
      paused games stay as they are, as do the title, rating, note and links.
    - When the playtime is the same, nothing changes.
    - A game in the bin is never touched, nor brought back.
    - Applying the same game again changes nothing.

  Background:
    Given Steam had
      | app id | name         | playtime minutes | last played          |
      | 4001   | Lantern Bay  | 0                |                      |
      | 4002   | Iron Orchard | 125              | 2026-11-02T19:30:00Z |

  Scenario: A game bought and never played is wanted
    When Steam has
      | app id | name        | playtime minutes | last played |
      | 4003   | Salt Meadow |                  |             |
    Then the game was added
    And the game "Salt Meadow" has
      | kind      | game                                    |
      | status    | want to                                 |
      | progress  | none                                    |
      | source id | steam:4003                              |
      | link      | https://store.steampowered.com/app/4003 |

  Scenario: A played game the hub lacks is in progress, with its playtime
    When Steam has
      | app id | name         | playtime minutes | last played               |
      | 4004   | Copper Tides | 46722            | 2026-05-12T21:05:00+02:00 |
    Then the game was added
    And the game "Copper Tides" has
      | status   | in progress                                 |
      | progress | 778.7 hours played, last played 12 May 2026 |

  Scenario: A wanted game that gets played is in progress
    When Steam has
      | app id | name        | playtime minutes | last played          |
      | 4001   | Lantern Bay | 45               | 2026-12-15T20:10:00Z |
    Then the game was updated
    And the change of "Lantern Bay" is announced and sent to search
    And the game "Lantern Bay" has
      | status   | in progress                                |
      | progress | 45 minutes played, last played 15 Dec 2026 |

  Scenario: A finished game played more keeps what the owner set
    Given the owner changed "Iron Orchard" to finished, rated 9
    When Steam has
      | app id | name         | playtime minutes | last played          |
      | 4002   | Iron Orchard | 300              | 2026-12-14T18:00:00Z |
    Then the game was updated
    And the game "Iron Orchard" has
      | status   | finished                                  |
      | rating   | 9 out of 10                               |
      | progress | 5.0 hours played, last played 14 Dec 2026 |

  Scenario: A game the owner set back to wanted stays wanted while the playtime is the same
    Given the owner changed "Iron Orchard" to want to
    When Steam has
      | app id | name         | playtime minutes | last played          |
      | 4002   | Iron Orchard | 125              | 2026-12-01T09:00:00Z |
    Then the game was left as it was
    And the game "Iron Orchard" has
      | status   | want to                                  |
      | progress | 2.1 hours played, last played 2 Nov 2026 |

  Scenario: A game in the bin is never touched
    Given the owner deleted "Lantern Bay"
    When Steam has
      | app id | name        | playtime minutes | last played          |
      | 4001   | Lantern Bay | 90               | 2026-12-15T20:10:00Z |
    Then the game was left in the bin
    And "Lantern Bay" is in the bin and not in the lists
    And the game "Lantern Bay" has
      | status   | want to |
      | progress | none    |

  Scenario: Applying the same game again changes nothing
    When Steam has
      | app id | name         | playtime minutes | last played          |
      | 4002   | Iron Orchard | 125              | 2026-11-02T19:30:00Z |
    Then the game was left as it was
    And no change of "Iron Orchard" was announced

  Scenario: A value Steam never gives is refused
    When Steam has
      | app id | name         | playtime minutes |
      | 4005   | Glass Harbor | about an hour    |
    Then the entry is refused for "playtimeMinutes"
