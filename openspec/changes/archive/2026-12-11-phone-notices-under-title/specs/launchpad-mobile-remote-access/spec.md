# launchpad-mobile-remote-access Delta: phone-notices-under-title

## MODIFIED Requirements

### Requirement: The phone notice names the hidden widgets (REQ-MRA-007)

When widgets are hidden on a phone (REQ-MRA-003), the notice at the top of the workspace SHALL say how many and name
them by title: "2 widgets do not work on a phone and are hidden: Snel beginnen (Word) and Assistent." (nl "2 widgets
werken niet op een telefoon en zijn verborgen: ..."), followed by a link "Which?" ("Welke?") that explains why a widget
can be hidden on a phone and that the person sees it on a larger screen. The notice SHALL replace the "view desktop
layout" link of REQ-MRA-003; there SHALL be no forced desktop layout on a phone. With more than three hidden widgets
the notice SHALL name three and count the rest. On a dashboard with a title widget (REQ-TTL-002) the notice SHALL sit
under the title widget, as a plain card with the set's hairline edge (board LpMobile).

#### Scenario: The notice follows the title widget
- **GIVEN** Mijn werkplek has a title widget and a widget not ready for a phone
- **WHEN** Pieter opens it at 390 px
- **THEN** the notice is shown below the title widget, not above it
