# Delta: first-paint-shell

## ADDED Requirements

### Requirement: REQ-FPS-012 The shell draws an announcement card's text

For a placement that wears the announcement frame (`content.frame: "announcement"`) and shows its announcements in
full without a toolbar, the first-paint shell SHALL draw the first announcement the mounted widget shows (its
category chip, title and body, in the mounted card's sizes) from the announcements and read-state reads the page
already carries, so the mounted card paints the same box and the page's first useful content stays the shell's paint
(REQ-FPS-007). The shell SHALL apply the widget's own choice: no notices, none the reader closed, only the
placement's category when it names one, none of its excluded categories. Without such an announcement the frame
keeps its placeholder.

#### Scenario: Today's announcement card

- **GIVEN** Pieter's board Today with the announcement frame showing category "Announcement", one item
- **WHEN** the page loads
- **THEN** the shell MUST show that announcement's chip, title and body in the frame
- **AND** the page's largest contentful paint MUST remain the shell's paint when the widget mounts

#### Scenario: The reader closed the announcement

- **GIVEN** the only announcement in the category is closed by the reader
- **WHEN** the page loads
- **THEN** the frame MUST show its placeholder rows, as the widget will show no card

@e2e exclude pinned by PHPUnit FirstPaintAnnouncementTest and FirstPaintShellTest; the paint itself is measured on the reference stack (REQ-FPS-007)
