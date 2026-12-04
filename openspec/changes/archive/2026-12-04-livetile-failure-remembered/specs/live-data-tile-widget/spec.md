# Delta: live-data-tile-widget

## ADDED Requirements

### Requirement: REQ-LIVETILE-003a A failed fetch is remembered for a short backoff

When resolving a tile's value fails, the system SHALL remember that failure for at most 60 seconds and never longer
than the tile's refresh interval. While a failure is remembered, the endpoint SHALL answer without a new upstream fetch,
with the same answer a failure gives (REQ-LIVETILE-003): the last-known value with `stale = true`, else
`{ value: null, stale: true }`, plus the refusal reason when the egress guard refused the address. After the backoff
the next call SHALL fetch again.

#### Scenario: An unreachable source does not hold up every page load

- **GIVEN** a tile whose source host does not resolve, resolved and failed 10 seconds ago
- **WHEN** the reader opens the page again
- **THEN** `GET /api/livetile/{placementId}` MUST answer `{ value: null, stale: true }` without contacting the source

@e2e exclude pinned by PHPUnit LiveTileServiceTest::testAFailedFetchIsRememberedForTheBackoff

#### Scenario: The source is back after the backoff

- **GIVEN** the same tile, its failure remembered 61 seconds ago, and the source answering again
- **WHEN** the endpoint is called
- **THEN** the system MUST fetch the source and return the new value with `stale = false`

@e2e exclude pinned by PHPUnit LiveTileServiceTest::testAFailedFetchIsRememberedForTheBackoff
