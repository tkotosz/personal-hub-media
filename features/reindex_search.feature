Feature: Send the search documents again
  In order to have the search find every entry after its index was emptied
  As the search service
  I want a service to send all its documents again when I ask

  Rules:
    - When the request names this service, or every service, each entry not in the bin is sent
      again, then the reindex is answered as completed with the count.
    - A request for other services only is left alone.

  Background:
    Given the owner has the movie "Paper Rivers", finished
    And the owner has the book "Glass Orchards", finished
    And the owner has the movie "Copper Bells", want to
    And the owner deleted "Copper Bells"

  Scenario: Every entry not in the bin is sent again
    When the search service asks every service to send its documents again
    Then 2 entries are sent again and the reindex is completed

  Scenario: A request for this service
    When the search service asks media to send its documents again
    Then 2 entries are sent again and the reindex is completed

  Scenario: A request for other services
    When the search service asks activities to send its documents again
    Then nothing is sent again
