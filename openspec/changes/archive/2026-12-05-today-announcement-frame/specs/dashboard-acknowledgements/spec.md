## ADDED Requirements

### Requirement: REQ-ACK-012 A placement can wear the announcement frame without a read gate
A placement whose content sets `frame: "announcement"` MUST wear the announcement frame of REQ-ACK-011 (the bar in the
primary colour, the 24px/20px inset) without asking for a read confirmation, and the announcement card inside it MUST
draw no box of its own. A placement without the key MUST look as before.

#### Scenario: Today's announcement card
@e2e exclude Unit: vitest src/components/__tests__/WidgetWrapper.announcement.spec.js
- GIVEN an announcements placement with `frame: "announcement"`, `category: "Announcement"` and `limit: 1`
- WHEN Pieter opens Today in the board look
- THEN the placement shows a 4px primary bar on its left edge and the announcement 24px in
- AND the category is a chip in the primary tint with the date beside it, the title 17px
- AND there is no second box around the announcement and no acknowledgement prompt

#### Scenario: A placement without the key
@e2e exclude Unit: vitest src/components/__tests__/WidgetWrapper.announcement.spec.js
- GIVEN an announcements placement without `frame`
- WHEN a reader opens the dashboard
- THEN the placement has no announcement frame and its cards keep their own box
