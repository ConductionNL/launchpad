## MODIFIED Requirements

### Requirement: REQ-EMB-009 — Token revocation takes effect within 60 seconds

#### Scenario: 9.10 — Soft revocation (can be undone)

@e2e exclude covered by EmbedTokenServiceTest::testAnUnrevokedTokenRecordsWhoRestoredItAndTellsItsCreator (phpunit)

- **GIVEN** a revoked token
- **WHEN** an admin un-revokes it
- **THEN** the token holds `unrevokedAt` and `unrevokedBy`, the audit line is still written, and the token's creator gets a Nextcloud notification
