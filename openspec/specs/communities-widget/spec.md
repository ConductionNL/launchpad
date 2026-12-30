# communities-widget Specification

## Purpose
The Communities widget lists the open Talk conversations a person may join, with the ones the organisation pinned
first, and joins one in a click.

## Requirements

### Requirement: The Communities widget lists open Talk conversations the viewer may join (REQ-COMM-001)

The Communities widget MUST list the open Talk conversations that Talk lets the viewer see, with name, description and member count, and MUST mark the ones the viewer already joined. It MUST call Talk as the signed-in user and MUST NOT store conversation data in LaunchPad.

#### Scenario: Pieter finds a community

- **GIVEN** Talk has an open conversation "Duurzaamheid" that all users may join, and Pieter placed a Communities widget on "Mijn werkplek"
- **WHEN** he opens the Workspace page
- **THEN** the widget lists "Duurzaamheid" with its description and member count and a "Join" button

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/CommunitiesWidget.spec.js 'lists each community with its description and member count, and a Join button' (vitest: the row shows the name, description, "14 members" and a "Join" button); tests/e2e/communities-widget.spec.ts also lists an open conversation with its Join button on a real Talk

### Requirement: One click joins a community (REQ-COMM-002)

"Join" MUST add the viewer to the conversation through Talk and change into "Open", which goes to the conversation in Talk.

#### Scenario: Join and open

- **GIVEN** "Duurzaamheid" shows "Join" for Pieter
- **WHEN** he clicks "Join"
- **THEN** he is a member of the conversation in Talk and the button reads "Open"
- **AND WHEN** he clicks "Open", Talk opens the conversation

@e2e tests/e2e/communities-widget.spec.ts (joins an open conversation on a real Talk, the button becomes "Open" and Talk lists the reader as a participant); CommunitiesWidget.spec.js 'joins in one click, and the button becomes Open' asserts the Join call and the Open link `/index.php/call/duurzaam42` (vitest)

### Requirement: Administrators pin official communities (REQ-COMM-003)

An administrator MUST be able to pin up to 20 Talk conversations. The widget MUST show pinned conversations the viewer may see first, marked "Pinned by your organisation", and the widget form MUST offer "Show only pinned".

#### Scenario: Pinned first

- **GIVEN** Noor pinned "Vraag het de ICT" and Pieter's widget lists "Duurzaamheid" and "Vraag het de ICT"
- **WHEN** Pieter opens the Workspace page
- **THEN** "Vraag het de ICT" is first and carries the mark "Pinned by your organisation"

@e2e tests/e2e/communities-widget.spec.ts (the pinned conversation is the first row and shows the pinned mark for a real reader); CommunitiesWidget.spec.js 'shows the pinned community first with its mark, and Open for one already joined' asserts the order and the text "Pinned by your organisation" (vitest)

### Requirement: Without Talk the widget explains itself (REQ-COMM-004)

When Talk is not enabled for the viewer, the widget MUST show "Communities need Nextcloud Talk. Ask your administrator to enable it." and MUST NOT call Talk.

#### Scenario: Talk disabled

- **GIVEN** Talk is disabled on the server
- **WHEN** Pieter opens a dashboard with a Communities widget
- **THEN** the widget shows the Talk message and no request to `/ocs/v2.php/apps/spreed` is made

@e2e exclude the CI instance runs Talk for the conversation tests, so Talk cannot be absent there; covered by src/components/Widgets/Renderers/__tests__/CommunitiesWidget.spec.js 'without Talk explains itself and calls nothing' (vitest)
