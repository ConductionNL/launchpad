# Delta: legacy-widget-bridge

## ADDED Requirements

### Requirement: A card of a widget the server does not have asks no items API

The widget catalogue the Workspace page carries SHALL be on `OCA.Dashboard`
before any card mounts. When no role allow-list applies, `OCA.Dashboard.getWidget`
SHALL answer a widget id outside the catalogue as serving no items API
(`itemApiVersions: []`), so the card asks neither widget-items API.

#### Scenario: Mail card without the Mail app

- **GIVEN** a board with a Nextcloud widget card for `mail-unread`, the Mail app not installed, and no role allow-list for the reader
- **WHEN** the Workspace loads
- **THEN** no `/apps/dashboard/api/v1/widget-items` or `/api/v2/widget-items` request is sent for `mail-unread` and the card shows its unavailable state

#### Scenario: Reader with a role allow-list

- **GIVEN** the reader's role allows only some widgets (`allowedWidgets` is a list)
- **WHEN** a card shows a widget outside the page's catalogue
- **THEN** `getWidget` answers null for it and the card asks the items API as before
