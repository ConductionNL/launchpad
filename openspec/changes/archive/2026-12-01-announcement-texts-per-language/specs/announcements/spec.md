# announcements

## MODIFIED Requirements

### Requirement: The announcement form as LpAnnouncements draws it (REQ-ANN-006)

The announcement form SHALL be a dialog in the one dialog shell (board `LpEditAnnouncement`; decision 29 Nov 2026:
kicker, title at the left, close in line, footer with Cancel and the primary action), opened over the Announcements
tab by New announcement and by Edit on a row (review 29 Nov 2026, item 52). The list SHALL stay a list: it SHALL NOT be
replaced by, or scroll to, a form. The kicker reads "Announcements" (nl "Aankondigingen"); the title reads "Edit
announcement" (nl "Aankondiging bewerken") for a stored one and "New announcement" (nl "Nieuwe aankondiging") for a new
one. The dialog is 960 px wide: the form at the left, "This is how it looks" (nl "Zo ziet het eruit") at the right, a
live preview of the card that follows every field, the reach ("Reaches 164 people in …") and "Preview as" with Check;
under 760 px the preview stacks under the form.

The form SHALL ask, in this order: Title, Text, Target group (groups, "everyone" when none is chosen), the kind as two
radio cards (News, shown in the Announcements widget; Maintenance notice, shown at the top of every dashboard until
the end time), Category, Publish on (optional) beside Show until, the switch "Ask for read confirmation" with "Confirm
before" under it, and the switch "Allow likes, comments and following". The footer SHALL hold Cancel and the primary
action at the right: Save for a stored announcement, Publish for a new one, or Schedule when Publish on is in the
future (REQ-ANN-001). For a stored announcement End now and Delete SHALL sit at the left of the footer; Delete asks
first. Closing the dialog SHALL return to the list on the filter the announcement is under, and the URL fragment
SHALL be `#announcements/<uuid>` while the dialog is open, so a link opens the dialog over the list.

Title and Text SHALL be edited per language (announcement-texts-per-language). Above Title the form SHALL show the
language switch as the widget window draws it (nextcloud-vue REQ-TWT-003): the announcement's languages as buttons,
the primary marked "Primary language" (nl "Hoofdtaal"), every other language with how many of its two texts it has
("1 of 2"), and "Add language" (nl "Taal toevoegen") with the language list of the dashboard Languages tab. A new announcement SHALL start with the author's Nextcloud language as its only and primary
language. Title and Text SHALL be `CnTranslatableTextField`s that edit the active language. A non-primary language
whose field is empty SHALL show the primary value as placeholder and a hint that readers in that language see the
primary text (nextcloud-vue `CnTranslatableTextField`: "Still empty: German readers see the English text"). The active non-primary language's
menu SHALL offer "Make primary" (REQ-ATL-003) and "Remove language", which asks first and removes that language's
title and text. The preview at the right SHALL show the active language. Only the primary title SHALL be required.

#### Scenario: Edit opens the dialog over the list

- **GIVEN** Femke is on the Announcements tab
- **WHEN** she chooses Edit on "Nieuwe werkwijze Woo-verzoeken vanaf 1 november"
- **THEN** the dialog "Edit announcement" opens over the list with the kicker "Announcements", the fields filled, the
  preview at the right, and End now and Delete at the left of the footer
- **AND** the list behind it is unchanged and the address ends in `#announcements/<uuid>`

#### Scenario: Write a news item

- **GIVEN** Femke chose New announcement on the Announcements tab
- **WHEN** she types the title
- **THEN** the preview at the right shows it at once, without saving, and the primary action reads Publish

#### Scenario: End an announcement now

- **GIVEN** the dialog of an active announcement
- **WHEN** Femke chooses End now
- **THEN** its end time becomes now, it leaves every reader's dashboard, the dialog closes and the list shows it under
  Ended

#### Scenario: Escape goes back to the list

- **GIVEN** the dialog is open with unsaved changes
- **WHEN** Femke presses Escape or chooses Cancel
- **THEN** the dialog asks whether to discard the changes, and on yes closes onto the unchanged list

#### Scenario: Add a Dutch translation

- **GIVEN** Femke, in English, edits "Case system maintenance on Saturday, 08:00 to 12:00"
- **WHEN** she chooses Add language, picks Nederlands and leaves Text empty
- **THEN** the switch shows English (primary) and Nederlands, Nederlands is active, the Title field is empty with the
  English title as placeholder, and Text shows the hint that Dutch readers see the English text
- **WHEN** she types "Onderhoud zaaksysteem zaterdag 08:00 tot 12:00" as Title and saves
- **THEN** a Dutch reader sees the Dutch title with the English text, and an English reader sees both in English

#### Scenario: The preview follows the active language

- **GIVEN** the dialog of an announcement in English and Dutch
- **WHEN** Femke switches to Nederlands
- **THEN** the preview at the right shows the Dutch title and text
