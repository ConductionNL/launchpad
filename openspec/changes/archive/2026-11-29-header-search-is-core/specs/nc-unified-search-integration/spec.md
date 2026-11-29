# Delta: nc-unified-search-integration

## REMOVED Requirements

### Requirement: REQ-SRCH-013 The top bar search shows its results under the field

**Reason:** Ruben's decision of 29 Nov 2026, under the rule of 28 Nov that no page differs from another in the shell.
To draw the list, LaunchPad hid core's search button on every LaunchPad page and put its own input in its place, so the
workplace field thematiq draws on that button was missing on /apps/launchpad/start while it showed on
/apps/deck/upcoming, and typing behaved differently on LaunchPad than everywhere else. The top bar belongs to Nextcloud
and thematiq, not to one app.

**Migration:** LaunchPad's dashboards and widgets are found through Nextcloud's own search dialog on every page
(REQ-SRCH-015), through the provider LaunchPad already registers. A results list under the field, if it is wanted
again, is a shell feature for every page and belongs in thematiq, fed by the unified search API; LaunchPad adds nothing
to the top bar for it. Search shortcuts keep working in the search widget and the Workspace quick search
(tile-quick-search REQ-SPX-002).

## ADDED Requirements

### Requirement: REQ-SRCH-014 LaunchPad leaves the top bar's search field to Nextcloud

LaunchPad MUST NOT hide, replace, wrap, move or restyle the top bar's search field (core's `.unified-search-menu` and
its `.unified-search-input__button`) on any of its pages. It MUST NOT add an element to `#header`, a class to the
header or a stylesheet rule that matches the header's search parts. The search field on a LaunchPad page MUST have the
same box, icon, label and behaviour as on any other app's page; only the words in the field MAY differ, as thematiq's
per-app placeholder sets them.

#### Scenario: The same field on LaunchPad and on Deck

- **GIVEN** Pieter is signed in with thematiq's workplace header, at 1440 x 900
- **WHEN** he opens /apps/launchpad/start and then /apps/deck/upcoming
- **THEN** on both pages the top bar shows core's search button, visible, with the same box (width, height, radius, border, fill), the same magnifier icon and the same label type
- **AND** no element with the class `lp-header-search-field` and no `.lp-header-search-host` class exists on either page

#### Scenario: Typing opens Nextcloud's search dialog on LaunchPad

- **GIVEN** Pieter is on /apps/launchpad/start
- **WHEN** he activates the top bar's search field and types "team"
- **THEN** Nextcloud's own search dialog opens with "team" as its query, as it does on /apps/deck/upcoming
- **AND** no LaunchPad list opens under the field

#### Scenario: A dashboard page carries no header code

- **GIVEN** the LaunchPad frontend bundle
- **WHEN** its entry point runs on a LaunchPad page
- **THEN** it does not call a header-search mount and no LaunchPad stylesheet rule matches `.unified-search-input__button` or `.unified-search-menu`

@e2e exclude a source-level guarantee, not a journey; the visible half is the first scenario, the code half is pinned by src/__tests__/noHeaderSearchOverride.spec.js (no import of a header-search mount in src/main.js, no selector on core's search parts in src/**/*.vue and src/styles/*.css)

### Requirement: REQ-SRCH-015 Dashboards and widgets are found from every page through Nextcloud's search

A person MUST find the dashboards and widget content they may see (REQ-SRCH-002 to REQ-SRCH-005) through the top bar's
field and Nextcloud's search dialog on every page, LaunchPad's own and any other app's. Each dashboard result MUST carry
the provider's detail line (who shared it and how many widgets it has, or the group it belongs to; REQ-SRCH-006), and
choosing a result MUST open the dashboard, or the dashboard with the widget's placement, as REQ-SRCH-011 describes.

#### Scenario: A dashboard found from Deck

- **GIVEN** Pieter can see the dashboards "Permits team" (shared by Marieke Jansen, 14 widgets) and "Zuiddrecht intranet" (group dashboard of Communications)
- **WHEN** he is on /apps/deck/upcoming and types "team" in the top bar's search field
- **THEN** Nextcloud's search dialog shows a Dashboards group with "Permits team" and the line "Shared by Marieke Jansen · 14 widgets"
- **AND** choosing it opens the dashboard "Permits team" in LaunchPad

#### Scenario: The same results on LaunchPad

- **GIVEN** the same dashboards
- **WHEN** Pieter types "team" in the top bar's field on /apps/launchpad/start
- **THEN** the dialog shows the same Dashboards group with the same results and detail lines as on /apps/deck/upcoming

#### Scenario: A dashboard someone may not see stays out

- **GIVEN** a dashboard "Board minutes" Pieter has no access to
- **WHEN** he searches "minutes" from any page
- **THEN** "Board minutes" is not in the Dashboards group

@e2e exclude the permission boundary is REQ-SRCH-005's and unchanged; covered by tests/e2e/nc-unified-search-integration.spec.ts and tests/Unit/Search/LaunchPadSearchProviderTest.php (permission denial), which this change does not touch
