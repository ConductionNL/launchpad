## ADDED Requirements

### Requirement: The workspace entry carries only what the first screen runs (REQ-SHELL-022)

The workspace entry bundle (`launchpad-main.js`) MUST NOT carry code that only
runs after a user action: dialogs and editors that open on demand, widget
forms and the toast library. Each MUST load
on first use, as its own chunk. Code the first screen runs (the dashboard
view, the grid, the widget frame and the renderers of the first viewport)
stays in the entry.

#### Scenario: a reader opens the Workspace
- GIVEN a person opens the Workspace and does nothing else
- THEN the browser does not load the add-widget dialog, the style editor, the widget forms or `@nextcloud/dialogs`

#### Scenario: the first toast of a page
- GIVEN a page on which no toast has been shown yet
- WHEN launchpad shows a toast
- THEN the toast library loads and the toast shows, in the order the calls were made
