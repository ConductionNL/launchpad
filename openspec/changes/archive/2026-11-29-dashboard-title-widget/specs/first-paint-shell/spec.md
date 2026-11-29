# Delta: first-paint-shell

## MODIFIED Requirements

### Requirement: The server renders the page header as text (REQ-FPS-001)

When the workspace opens on a dashboard, the server SHALL render the dashboard's title widget (dashboard-title-widget
REQ-TTL-001) in the page's HTML, before any script runs (board `launchpad/LpLaden`): the dashboard's name as the
page's `h1` with its subline, at the title placement's grid position and size like every other frame (REQ-FPS-002).
In greeting mode the subline SHALL carry the greeting, the reader's first name and today's date in the reader's
language and time zone (lpvandaag-start-page), and the week number when the placement sets `showWeek`; in
description mode the description and the line of dashboards REQ-DPD-001; in mode `none` nothing. The page header row
above the grid SHALL carry no title: its actions (Meer, Download, the period control) SHALL be drawn as boxes of
their mounted size with their label, `aria-hidden` and not focusable, until the page takes over. The title SHALL be
real text, styled by an inline style block in the workspace template so it paints without waiting for a stylesheet
or script. Every value SHALL be escaped; the shell SHALL NOT print HTML from the database.

#### Scenario: Vandaag paints its greeting before the script runs

- **GIVEN** Pieter Jansen, language Dutch, time zone Europe/Amsterdam, whose start page is Mijn werkdag with its title
  widget in greeting mode at columns 1 to 6 of row 1
- **WHEN** he opens the start page on Monday 5 October 2026 at 13:10 with JavaScript disabled
- **THEN** the page shows the title "Vandaag" and "Goedemiddag, Pieter · maandag 5 oktober 2026" as text, inside the
  first grid frame at the widget's position
- **AND** the screen reader reads them as the page's heading and text

#### Scenario: A dashboard without a greeting paints its name

- **GIVEN** Marieke opens her dashboard "Projecten" with the description "Lopende projecten van team Ruimte" and the
  title widget in description mode
- **WHEN** the page's HTML arrives, before the script has run
- **THEN** the page shows the heading "Projecten" and the description at the title widget's position, and no heading
  above the grid

#### Scenario: A dashboard name with markup stays text
@e2e exclude an escaping property of the server template; pinned by tests/Unit/Service/FirstPaintShellTest.php::testEscapesEveryPrintedValue (a dashboard named `<img src=x onerror=alert(1)>` and a widget title with markup come out escaped)

- **GIVEN** a dashboard named `<b>Team</b>`
- **WHEN** the workspace opens on it
- **THEN** the heading reads `<b>Team</b>` as text and no element is created from it
