# Delta: dashboards

## ADDED Requirements

### Requirement: REQ-PUB-002a The embed subjects are read once, not per page render

Whether an embed token names a dashboard (REQ-PUB-002) SHALL be answered from a list of the dashboards the embed
tokens name, kept in the distributed cache for at most five minutes, instead of reading every embed token on each page
render. Every create, update, revoke or delete of an embed token through LaunchPad SHALL drop the kept list, so the
next render reads the tokens again. When the token store cannot be read nothing SHALL be kept.

#### Scenario: A page render does not read the embed tokens again

- **GIVEN** Sanne's personal board "Mijn week" without readers, and the embed subjects were read by an earlier render
- **WHEN** she opens the page again within five minutes
- **THEN** the render MUST answer REQ-PUB-002 without reading the embed tokens through OpenRegister

@e2e exclude pinned by PHPUnit DashboardAudienceTest::testTheEmbedSubjectsAreReadOnce

#### Scenario: A new embed token counts at once

- **GIVEN** the same board and a kept list that does not name it
- **WHEN** an administrator creates an embed token for "Mijn week" and Sanne then saves a change
- **THEN** the board MUST have readers and the change MUST go to the draft flow

@e2e exclude pinned by PHPUnit EmbedObjectStoreTest::testATokenWriteDropsTheKeptSubjects
