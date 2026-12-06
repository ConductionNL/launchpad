# Delta: widgets

## ADDED Requirements

### Requirement: A Nextcloud widget's items are asked on the API it serves

The widget metadata launchpad puts on `OCA.Dashboard.widgets` SHALL carry the
widget's `itemApiVersions` from the widget catalogue, so a board asks a
Nextcloud widget's items only on the items API that widget serves.

#### Scenario: Recommended files on a board

- **GIVEN** a board with the Recommendations app's widget as a list, and the catalogue saying `itemApiVersions: [1]`
- **WHEN** the board loads
- **THEN** its items are asked once, on `/apps/dashboard/api/v1/widget-items`, and not on v2
