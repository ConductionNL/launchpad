## ADDED Requirements

### Requirement: A dashboard look exposes its background colour as a variable
A dashboard whose look has a background colour MUST expose that colour as `--launchpad-look-background` on its
dashboard region, beside the region's `background-color`. A dashboard without a background colour MUST NOT set it.

#### Scenario: the kvk KCC page carries its ground to the window's sides
- GIVEN the kvk-boards seed is loaded and the kvk theme set is active
- WHEN sanne.verhoeven opens the KCC page at 1440px
- THEN the region carries `--launchpad-look-background: #efefef`
- AND the page is #efefef from the window's left edge to its right edge, as board kvk/Dashboard

#### Scenario: a dashboard that follows the theme
- GIVEN a dashboard without a look background
- WHEN it opens
- THEN its region carries no `--launchpad-look-background`

### Requirement: The kvk KCC page draws no discussion box
The kvk-boards seed MUST switch the KCC page's conversation off, so no discussion card sits above its greeting.

#### Scenario: the KCC page opens with its greeting first
- GIVEN the kvk-boards seed is loaded
- WHEN sanne.verhoeven opens the KCC page
- THEN no "Gesprek" card is drawn and the greeting is the first thing under the header bar
