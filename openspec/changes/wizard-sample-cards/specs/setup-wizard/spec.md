# Delta: setup-wizard

## REMOVED Requirements

### Requirement: REQ-WIZ-005 Step 3 — Demo Data Installation (Embedded Component Reuse)

**Reason**: board `launchpad/LpInstellen` draws step 3 as sample cards with a Load button each, not the embedded Demo
data component with checkboxes installed on Next (done-launchpad 28 Nov 2026; boards are canon).

**Migration**: replaced by "REQ-WIZ-005 Step 3 — Sample dashboards" below. The Demo data tab keeps the full showcase UI.

## ADDED Requirements

### Requirement: REQ-WIZ-005 Step 3 — Sample dashboards

Step 3 MUST follow board `launchpad/LpInstellen`: one intro line and one compact sample card per wizard sample (REQ-DEMO-012), each with a Load button or, once installed, a "Loaded" pill. The step MUST NOT embed the Demo data tab's showcase component and MUST NOT show checkboxes; the Demo data tab keeps the full showcase UI.

#### Scenario: The card shows what the board draws
- GIVEN the wizard is on step 3
- WHEN the admin views the step
- THEN the intro line MUST read "Choose samples to see how Launchpad works. You can delete them later in the Demo data tab."
- AND the cards MUST sit in a grid of cards at least 190 px wide
- AND each card MUST show the sample's name, its description and a count line from `dashboardCount` and `widgetCount` ("4 dashboards · 31 widgets", singular and plural translated)
- AND a loaded card MUST carry the primary border and the light primary background with a green "Loaded" pill

#### Scenario: Step 3 shows the sample cards as drawn
- GIVEN the wizard is on step 3
- WHEN the admin views the step
- THEN the intro line and one card per wizard sample MUST be visible, in the order the list endpoint gives
- AND each card MUST show the name, the description and the count line
- AND a sample that is not installed MUST show a Load button
- AND there MUST be no checkbox and no uninstall action on the step

#### Scenario: Load installs the sample at once
- GIVEN the KCC card shows Load
- WHEN the admin presses Load
- THEN the system MUST install that showcase through `POST /api/admin/demo-showcases/{id}/install`
- AND while it installs, the button MUST show a busy state and refuse a second press
- AND when it is installed the card MUST show the "Loaded" pill in the loaded card style
- AND the wizard MUST stay on step 3

#### Scenario: A failed load says so on its card
- GIVEN the install of a sample fails
- WHEN the admin pressed Load
- THEN the card MUST keep its Load button and show the error message on the card
- AND the other cards MUST stay as they were

#### Scenario: An installed sample shows Loaded when the step opens
- GIVEN the showcase `zuiddrecht-intranet` is already installed
- WHEN the admin reaches step 3, or returns to it with Back
- THEN the Municipal intranet card MUST show "Loaded"
- AND nothing is installed again

#### Scenario: Next and Skip step install nothing
- GIVEN step 3 is displayed and no sample was loaded
- WHEN the admin presses "Next" or "Skip step"
- THEN the wizard MUST advance to step 4 without installing anything
