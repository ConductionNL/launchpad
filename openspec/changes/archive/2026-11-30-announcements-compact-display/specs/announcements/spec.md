# Delta: announcements

## MODIFIED Requirements

### Requirement: The Announcements widget only shows (REQ-ANN-010)

The Announcements widget SHALL show the announcements that target the reader, each with its title, date, a short text,
the read row (REQ-ANN-007) and Open (REQ-ANN-011). It SHALL NOT offer New announcement, an edit form, likes, comments or
follow (Ruben's review of 27 Nov 2026, items 15 and 16). For a manager it SHALL show Manage, which opens the
Announcements tab on that announcement. The widget's settings SHALL only set what it shows (categories, how many, and
the display).

The widget SHALL have two displays. `full`, the default, is the list above. `compact` (LpIntranet's "Nieuws", the
coordinator's decision of 30 Nov 2026) SHALL show each announcement as one row: its title, and under it its category
and the day it was published (today, the weekday within the past week, otherwise the date), the rows
divided by a rule. A compact row SHALL open the announcement's view (REQ-ANN-011), where the read row is. The compact
display SHALL NOT show the category filter, the read row, the x or Manage.

#### Scenario: Pieter's widget has no management or social buttons

- **GIVEN** Pieter is a reader
- **WHEN** his dashboard shows the Announcements widget
- **THEN** each item shows the check, the x and Open, and no like, comment, follow, New or Edit button

#### Scenario: Femke manages from the widget

- **GIVEN** Femke holds the announcements setting
- **WHEN** she chooses Manage on an item
- **THEN** the Announcements tab of the admin page opens on that announcement

#### Scenario: The compact news list

- **GIVEN** the "Nieuws" card on LpIntranet is the Announcements widget with display `compact` and category
  "zuiddrecht.nl"
- **AND** "Gemeente Zuiddrecht start proef met deelauto's in Oosthaven" was published today
- **WHEN** Pieter opens the dashboard
- **THEN** the card lists that title with "zuiddrecht.nl · vandaag" under it, above a rule and the next row
- **AND** the card shows no category filter, no check, no x and no Manage
- **AND** choosing the row opens the announcement's view with its read row
