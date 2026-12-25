## ADDED Requirements

### Requirement: An announcement has several categories (REQ-ANN-020)

An announcement MUST be able to carry several categories, each 1 to 64 characters, at most 10, without doubles. The API
MUST take them as `categories` (a list of names) and MUST keep taking the older single `category`, which becomes a list
of one; it MUST refuse a `categories` value that is not a list of names, or holds more than 10, with HTTP 400. The API
MUST answer `categories` beside `category`, which holds the first category. An announcement stored before this
requirement MUST read its single category as a list of one. The form MUST offer the categories already in use as a
multi-select and MUST take a new category typed in. Followers of any of an announcement's categories MUST be notified
once. A widget filtered on a category MUST show an announcement that has that category among others; a placement's
excluded categories MUST hide an announcement only when every category it has is excluded.

#### Scenario: Two categories, one typed new

- **GIVEN** announcements already use the category "Privacy"
- **WHEN** Karin picks "Privacy" and types "ICT" in the Categories field, presses Enter and publishes
- **THEN** the announcement is stored with `categories` ["Privacy", "ICT"] and `category` "Privacy"
- **AND** its card shows "Privacy, ICT"

#### Scenario: Followers of either category are told

- **GIVEN** Pieter follows "Privacy" and Sanne follows "ICT"
- **WHEN** an announcement for everyone with categories "Privacy" and "ICT" is published
- **THEN** Pieter and Sanne each get one notification

@e2e exclude covered by AnnouncementFollowNotifierTest::testFollowersOfEveryCategoryAreTold (phpunit)

#### Scenario: An older announcement keeps its category

- **GIVEN** an announcement stored with only `category` "HR"
- **WHEN** the migration has run and a manager opens it
- **THEN** its categories read ["HR"]

@e2e exclude covered by AnnouncementInputTest::testAnOlderRowReadsItsCategoryAsAList (phpunit)
