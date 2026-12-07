## ADDED Requirements

### Requirement: An announcements placement can hide its filter toolbar
The announcements widget's full display MUST hide its toolbar (category filter and Manage) when the placement content
sets `showFilter: false`, and MUST show it when the key is absent or true. The cards keep their read row.

#### Scenario: A placement fixed on one category
@e2e exclude Unit: vitest src/components/Announcements/__tests__/announcements.spec.js
- GIVEN an announcements placement with `category: "Announcement"`, `limit: 1` and `showFilter: false`
- WHEN a reader opens the dashboard
- THEN the placement shows one announcement card with its read row
- AND no category filter or Manage button

### Requirement: A seeded announcement can ask for a read confirmation
A demo seed announcement MAY carry `requiresConfirmation: 1` and `confirmBeforeDays: <n>`; the loader MUST store the
requirement and a deadline n whole days after loading. Without them the announcement asks for no confirmation.

#### Scenario: The zuiddrecht Today page after loading the demo
@e2e exclude Unit: phpunit tests/Unit/Service/DemoSeedIntegrityTest.php
- GIVEN an administrator ran `occ launchpad:demo:load`
- WHEN Pieter opens Today
- THEN the top right shows the Woo announcement as a card with Read, the x, its deadline and Open
- AND no blocking acknowledgement prompt and no "item to acknowledge" pill
- AND the News list does not repeat the announcement
