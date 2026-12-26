# workspace-api-reads Specification

## Purpose
The workspace page carries its first API reads in its initial state
(`WorkspaceApiReads`), so the browser does not send them as their own
requests in the boot burst. A read that is refused or fails is left out and
the browser asks it as before.

## Requirements

### Requirement: The workspace carries its read state, resolved version and attention sources

The workspace page SHALL carry, with its other first API reads, the answers of
`GET /api/announcements/read-state`; of `GET /api/dashboards/{uuid}/resolved`
when the dashboard it opens has more than one language version; and of
`GET /api/attention/sources` when that dashboard shows a visible attention
widget. A read that is refused or fails SHALL be left out, so the browser asks
it as before.

#### Scenario: A KvK start board

- **GIVEN** a reader whose start board has language versions and an attention widget
- **WHEN** the workspace page loads
- **THEN** none of the three reads is sent as a request; the page answers them from its initial state

@e2e exclude covered by WorkspaceApiReadsTest::testAKvkStartBoardCarriesAllThreeReads (phpunit; read state, resolved version and attention sources all carried) and src/utils/__tests__/carriedApiReads.spec.js 'answers a carried GET without sending it' and 'hands each carried read out once' (vitest)

#### Scenario: A dashboard without versions or attention widget

- **GIVEN** a dashboard with one language and no attention widget
- **WHEN** the workspace page loads
- **THEN** only the read state is carried; no resolved version and no attention sources are read on the server

@e2e exclude covered by WorkspaceApiReadsTest::testTheReadStateIsCarried, WorkspaceApiReadsTest::testTheResolvedVersionIsCarriedOnlyForADashboardWithVersions and WorkspaceApiReadsTest::testTheAttentionSourcesAreCarriedOnlyWithAnAttentionWidget (phpunit): of the three reads only the read state is carried, and neither the translation nor the attention controller is built
