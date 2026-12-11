# announcements Delta: today-announcement-small-card

## ADDED Requirements

### Requirement: The single card has a small size for a three-row card (REQ-ANN-016)

With `content.cardSize: "small"` the single display (REQ-ANN-014) SHALL draw the card as board LpToday does: no Required
chip, a 17px title, "Read" on the check and "Open" on the view button, the deadline (and for a manager the confirmed
count) without the "check and x both count as read" note, and an 8px rhythm. Its read row SHALL fit inside a card three
grid rows high. Without the key the card SHALL stay as REQ-ANN-014 draws it.

#### Scenario: Pieter confirms on Today
@e2e exclude Unit: vitest src/components/Widgets/Renderers/__tests__/AnnouncementsWidget.single.spec.js; compdiff LpToday
- **GIVEN** Today's announcement placement has `display: "single"`, `cardSize: "small"` and category "Announcement"
- **WHEN** Pieter opens Today at 1920px
- **THEN** the card shows the Announcement chip, the author and time, the title, the text and Read, the x, the deadline
  and Open, all inside the card
