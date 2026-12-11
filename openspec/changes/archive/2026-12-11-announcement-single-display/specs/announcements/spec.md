# announcements Delta: announcement-single-display

## ADDED Requirements

### Requirement: The announcements widget can show one announcement as the board's card (REQ-ANN-014)

The announcements widget SHALL have a display `single`. It SHALL show one announcement: the one whose uuid is
`content.announcement` when that announcement reaches the reader, else the first one the placement would list (news
only, newest first, after its category, excluded categories and the reader's closed ones). When the named announcement
does not reach the reader or the reader closed it, the widget SHALL show "No announcements".

The card SHALL show, in this order: a head row with the category as a chip in the primary tint, a "Required" chip with
a lock when the announcement asks for a read confirmation, and the author's name and the publication day with its time;
the title as a 20px heading; the full text; and a foot row under a rule with "I have read this" (primary; "Read" once
confirmed), the x, a line with the deadline and, for a manager, "{confirmed} of {audience} colleagues confirmed",
then Open announcement and, for a manager, Manage. The check and the x SHALL confirm as in REQ-ANN-007. Only a
manager SHALL see the confirmed count; it SHALL come from the receipt counts of REQ-ANN-008, and the widget SHALL not ask
for them for a reader.

The widget's form SHALL keep `single` and `content.announcement` when the placement has them; it need not offer them.

#### Scenario: Hanneke sees the Woo card with its count
@e2e exclude Unit: vitest src/components/Widgets/Renderers/__tests__/AnnouncementsWidget.single.spec.js; compdiff LpIntranet
- **GIVEN** an announcements placement with `display: "single"` naming "Nieuwe werkwijze Woo-verzoeken vanaf 1 november"
- **AND** the announcement asks for a read confirmation, 128 of its 164 readers confirmed it
- **AND** Hanneke manages announcements
- **WHEN** she opens the intranet
- **THEN** the card shows the Announcement and Required chips, the author and time, the 20px title and the full text
- **AND** its foot row shows "I have read this", the x, the deadline with "128 of 164 colleagues confirmed",
  Open announcement and Manage

#### Scenario: Pieter sees no count
@e2e exclude Unit: vitest src/components/Widgets/Renderers/__tests__/AnnouncementsWidget.single.spec.js
- **GIVEN** the same placement and Pieter is a reader
- **WHEN** he opens the intranet
- **THEN** the foot row shows the deadline without a confirmed count and no Manage
- **AND** no receipt counts are asked for

#### Scenario: A closed announcement leaves the card
@e2e exclude Unit: vitest src/components/Widgets/Renderers/__tests__/AnnouncementsWidget.single.spec.js
- **GIVEN** Pieter closed the announcement with the x
- **WHEN** the widget renders
- **THEN** it shows "No announcements"

### Requirement: The zuiddrecht intranet shows the Woo announcement as one card (REQ-ANN-015)

The zuiddrecht demo seed SHALL place the intranet's Woo item as an announcements placement with display `single` naming
the seeded Woo announcement, framed as an announcement (REQ-ACK-012), without its own title row and without a widget
acknowledgement; the announcement's own read confirmation (REQ-ANN-007) SHALL be the card's read row.

#### Scenario: The intranet after loading the demo
@e2e exclude Unit: phpunit tests/Unit/Service/DemoSeedServiceTest.php
- **GIVEN** an administrator loaded the zuiddrecht seed
- **WHEN** a member of the employees group opens "Zuiddrecht intranet"
- **THEN** the 8-column card at the top left shows the Woo announcement with its read row
- **AND** no widget acknowledgement prompt is drawn for it
