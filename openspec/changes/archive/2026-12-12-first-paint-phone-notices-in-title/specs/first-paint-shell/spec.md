# first-paint-shell Delta: first-paint-phone-notices-in-title

## ADDED Requirements

### Requirement: REQ-FPS-013 On a phone the shell draws the notices in the title's frame

On a screen narrower than 768 px, on a dashboard with a title widget, the first-paint shell SHALL draw the install
offer (REQ-PLB-009) and the hidden-widgets notice (REQ-MRA-007) inside the title widget's frame, under the title, as
the mounted page does (board LpMobile). The title's frame SHALL keep the height of its content, in the grid's rows,
and every frame under it SHALL move by what the title's frame grows or shrinks against its authored rows, so each frame
sits where the mounted grid puts its card. The page SHALL take over from the shell only once the title's cell has its
content's height. On a wider screen nothing changes.

#### Scenario: The install offer on a phone

- **GIVEN** Pieter opens his dashboard with a title widget at 390 px in a browser tab
- **WHEN** the page paints before its scripts arrive
- **THEN** the offer to put Launchpad on the home screen is drawn under the title, inside the title's frame
- **AND** every other frame sits within 1 px of where the mounted page draws its card, and nothing moves at the
  hand-over
