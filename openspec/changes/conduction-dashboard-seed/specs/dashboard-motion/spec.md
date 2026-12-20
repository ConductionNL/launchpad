## ADDED Requirements

### Requirement: REQ-MOT-001 Cards enter once, in reading order
Outside edit mode the cards of a dashboard SHALL enter once when the grid is drawn: from invisible and a few pixels low
to their place, one after the other in reading order (row, then column), a stagger step apart. The title and the
`today-first` hero SHALL NOT take part; the hero animates its own rows (REQ-TFW-006).

#### Scenario: The Conduction dashboard opens
- GIVEN the `conduction` template
- WHEN a reader opens it
- THEN the two figures enter first, then the cards below them, each a stagger step after the one before
- AND the title and the hero are there at once

@e2e exclude Motion is CSS; pinned by dashboardMotion.spec.js and checked in a browser.

### Requirement: REQ-MOT-002 Hover answers without moving what someone reads
Outside edit mode every framed card, a figure (`stat`) included, SHALL answer a hover the same way: it darkens its
hairline and stays where it is. A list row SHALL fade its background in. Text SHALL NOT move.

#### Scenario: Hovering a figure and a list
- GIVEN the `conduction` dashboard
- WHEN a reader points at "Klanttickets" the figure and then at a row of "Mijn leads"
- THEN the figure darkens its hairline exactly as the list card does, and neither card moves
- AND the row's background fades in

@e2e exclude Motion is CSS; pinned by dashboardMotion.spec.js and checked in a browser.

### Requirement: REQ-MOT-003 Themes tune the motion, reduced motion stops it
The tempos, easing, stagger, rise, lift and hover hairline SHALL be custom properties (`--lp-motion-fast`,
`--lp-motion-enter`, `--lp-motion-ease`, `--lp-motion-stagger`, `--lp-motion-rise`, `--lp-motion-lift`,
`--lp-motion-hover-line` and the hero's own) with defaults of zero specificity, so any theme can set them. Under
`prefers-reduced-motion: reduce` no card SHALL animate, transition or move on hover.

#### Scenario: A reader who asked for less motion
- GIVEN a system set to reduce motion
- WHEN the reader opens any dashboard and points at its cards
- THEN every card is in place at once and nothing moves on hover

@e2e exclude Motion is CSS; checked in a browser with reduced motion emulated.
