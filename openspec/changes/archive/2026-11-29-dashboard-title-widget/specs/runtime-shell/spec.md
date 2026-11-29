# Delta: runtime-shell

## MODIFIED Requirements

### Requirement: The page header holds only launchpad's own actions (REQ-SHELL-NOBQ)

The row above the dashboard grid SHALL hold launchpad's own actions only, right-aligned: Meer, and Download and the
period control when the dashboard has them. It SHALL carry no title and no meta line: the dashboard's title is the
title widget inside the grid (dashboard-title-widget REQ-TTL-001, board `launchpad/LpTitelWidget`). On a narrow
screen the row SHALL keep the Meer icon button. Launchpad's pages SHALL NOT show the Buildiq in-app edit button, also
where Buildiq is enabled; the manifest SHALL set `openbuildEditable: false`.

#### Scenario: Buildiq is enabled

- **GIVEN** an instance with Buildiq enabled
- **WHEN** a person opens a launchpad dashboard
- **THEN** the page header shows no Buildiq edit button

#### Scenario: Only Meer above the grid

- **GIVEN** Pieter opens "Mijn werkplek", which has no period field and no download
- **WHEN** the page renders
- **THEN** the row above the grid holds the Meer button and no heading text, and the `h1` "Mijn werkplek" is inside
  the grid
