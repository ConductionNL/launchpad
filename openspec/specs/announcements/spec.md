# announcements Specification

## Purpose
News items and notices an author publishes to the people they target: news shows in the announcements widget, where
readers like and comment through Nextcloud's comments and follow categories, and a notice shows as a banner above every
dashboard of the people it targets until its end time.

## Requirements

### Requirement: Authors publish targeted announcements (REQ-ANN-001)

Administrators and the people to whom Nextcloud's admin delegation gives Launchpad's announcements setting
(admin-settings REQ-ADM-034) MUST be able to write an announcement, on the Announcements tab of Launchpad's admin page
(REQ-ANN-006), with a title, text, optional category, target groups, an optional publish time and a required end time
("Show until", nl "Tonen tot"). The server MUST check that setting before every create, change, publish, end or delete.
The server MUST show a published announcement only to people in its target groups (everyone when none are set) between
its publish time and its end time, and MUST show drafts only to managers. The server MUST refuse a new announcement
without an end time, or with an end time before its publish time, with HTTP 400; an announcement stored before this rule
without an end time MUST keep showing until a manager sets one. The form MUST explain that the announcement disappears
from every dashboard after its end time, MUST name the end time in its preview ("zichtbaar tot 30 oktober 17:00"), and
its confirm button MUST read "Schedule" ("Inplannen") when the publish time lies in the future and "Publish" otherwise.

#### Scenario: News for one group

- **GIVEN** Karin holds the announcements setting
- **WHEN** she publishes "Inloopspreekuur privacy" in category "Privacy" for group "Medewerkers", shown until Friday 17:00
- **THEN** Pieter, a member of "Medewerkers", sees it in his Announcements widget
- **AND** Sanne, who is not a member, does not see it and gets 404 when she requests it by id

#### Scenario: Reader cannot author

- **GIVEN** Pieter is not an administrator and does not hold the announcements setting
- **WHEN** he sends `POST /api/announcements`
- **THEN** the response is 403

#### Scenario: An end time is required

- **GIVEN** Karin writes an announcement without a "Show until"
- **WHEN** she sends `POST /api/announcements`
- **THEN** the response is 400 and names the missing end time

#### Scenario: The announcement disappears after its end time

- **GIVEN** an announcement shown until 30 October 17:00
- **WHEN** Pieter opens his dashboard on 30 October at 17:01
- **THEN** the announcement is not shown

#### Scenario: Scheduling for later

- **GIVEN** Karin sets the publish time to next Monday 08:00 on the Announcements tab
- **THEN** the confirm button reads "Schedule"

### Requirement: Readers like and comment through Nextcloud comments (REQ-ANN-002)

Readers MUST be able to like an announcement that targets them and, when the author allowed it, comment on it, in the
announcement's own view (REQ-ANN-011), not in the widget. Likes and comments MUST be stored by Nextcloud's comments
service, not in Launchpad tables, and the view MUST show the like and comment counts.

#### Scenario: Pieter likes and comments

- **GIVEN** the announcement "Nieuwe werkplekken op de 3e verdieping" allows comments and targets everyone
- **WHEN** Pieter opens it from the widget, likes it and comments "Komen er ook sta-bureaus?"
- **THEN** the view shows 1 like and 1 comment
- **AND** his comment is visible to every reader of the announcement

### Requirement: Readers follow categories (REQ-ANN-003)

A reader MUST be able to follow and unfollow an announcement's category from the announcement's own view (REQ-ANN-011),
not from the widget. When an announcement in a followed category becomes visible to a follower, the follower MUST
receive one Nextcloud notification.

#### Scenario: Follow Privacy

- **GIVEN** Pieter follows "Privacy" from the view of a Privacy announcement
- **WHEN** Karin's scheduled announcement "Nieuwe privacyverklaring" in "Privacy" reaches its publish time
- **THEN** Pieter gets one notification "New announcement in Privacy: Nieuwe privacyverklaring"

### Requirement: Authors preview before publishing (REQ-ANN-004)

The editor MUST offer a preview that renders the announcement with the same component readers see, as a card for news and as a banner for a notice, together with the number of people the targeting reaches. Publishing MUST be a separate action after the preview.

#### Scenario: Preview a notice

- **GIVEN** Karin writes a notice "Onderhoud zaaksysteem zaterdag 08:00 tot 12:00" for group "Burgerzaken"
- **WHEN** she chooses "Preview"
- **THEN** she sees the warning banner as readers will and "Reaches 42 people"
- **AND** nobody else sees it until she chooses "Publish"

### Requirement: Notices show above every targeted dashboard for their period (REQ-ANN-005)

A notice MUST have an end time. While it is visible it MUST show as a banner above the dashboard grid on the Workspace
page of everyone it targets, whichever dashboard they open, with its level shown by icon and text, not colour alone, and
with the read row of REQ-ANN-007 (boards LpIntranet, LpToday), with the same meaning as in the widget: the check MUST
confirm the notice and hide the banner for that reader at once, with no read remnant left in its place, and the x
MUST confirm it and hide the banner the same way. A confirmed notice MUST stay hidden after a reload and MUST stay
listed as read in the Announcements widget. Every notice MUST show both; a stored "may not be dismissed" setting MUST be ignored.

#### Scenario: Maintenance banner

- **GIVEN** a published warning notice for "Burgerzaken" from Friday 17:00 to Saturday 12:00
- **WHEN** Pieter, in "Burgerzaken", opens any dashboard on Friday at 18:00
- **THEN** he sees the banner "Onderhoud zaaksysteem zaterdag 08:00 tot 12:00" with a warning icon, the check and the x
- **AND** on Saturday at 12:01 the banner is gone

#### Scenario: Notice without an end time

- **GIVEN** Karin writes a notice
- **WHEN** she tries to publish it without an end time
- **THEN** publishing fails with "A notice needs an end time"

#### Scenario: The check hides the banner

- **GIVEN** a notice for everyone
- **WHEN** Sanne presses its check
- **THEN** the banner disappears at once, with no read state left in its place, and Sanne is counted as confirmed via check
- **AND** after a reload the banner stays gone

#### Scenario: The x on a notice confirms it

- **GIVEN** a notice for everyone
- **WHEN** Pieter presses its x
- **THEN** the banner closes for him and the Announcements tab counts him as confirmed via x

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

### Requirement: An announcement asks for a read confirmation (REQ-ANN-007)

Every announcement SHALL show a read row to each reader in its audience, in the widget, on the banner and in its own
view: a check ("Read", nl "Gelezen") and an x, and, when the author asked for a confirmation, the date to confirm before.
Pressing the check or the x SHALL record a confirmation for that reader with which of the two they pressed; both count
as confirmed (Ruben's review of 27 Nov 2026, item 15). In the widget and on the banner alike, the check SHALL mark the item
read and keep it shown, and the x SHALL hide it for that reader (Ruben, 27 Nov 2026). The confirmations SHALL feed Seen and confirmed (REQ-ANN-009).

#### Scenario: Confirm before Friday

- **GIVEN** the announcement asks for confirmation before Friday 30 October
- **THEN** each reader sees the check, the x and "Confirm before 30 October"
- **AND** the preview on the tab says "Confirm before 30 October"

#### Scenario: The check confirms

- **GIVEN** Pieter sees the announcement in his widget
- **WHEN** he presses the check
- **THEN** the check is filled, the item stays, and he is counted as confirmed via check

### Requirement: The Announcements tab lists every announcement (REQ-ANN-008)

The Announcements tab of Launchpad's admin page (board LpAnnouncements) SHALL list every announcement, news and notices,
active, scheduled and ended, under a radio filter Show (Active, the default, Scheduled, Ended, All; a draft is under All),
each with its kind, its status and period as one pill, the number of people who have seen it and who have confirmed
it, and the actions Edit and Seen and confirmed (published, not scheduled); under the list New announcement. After a
save the list shows the filter the saved announcement is under. Below it, a second list "Widgets that
ask for confirmation" SHALL hold every widget placement that asks readers to confirm (dashboard-acknowledgements
REQ-ACK-008). It SHALL be reachable from Settings in
the More menu (entry Announcements) and from the widget's Manage link, for managers only. The tab's open announcement and
section SHALL be in the URL fragment.

#### Scenario: Femke opens the tab

- **GIVEN** Femke holds the announcements setting and is not an administrator
- **WHEN** she chooses Announcements under Settings in the More menu
- **THEN** the Announcements tab opens and lists the active, scheduled and ended announcements with their seen and
  confirmed counts

### Requirement: Seen and confirmed per announcement (REQ-ANN-009)

Seen and confirmed (board LpReadReceipts) SHALL show, for one announcement, the audience size, how many have seen
it and not yet seen it, how many confirmed via the check and via the x, and how many have not confirmed, as six figures
under the title 'Seen and confirmed: <announcement>' with the audience and deadline line and a 'Back to the announcement'
link; a radio filter Show with Everyone, Confirmed, Seen, Not confirmed yet, Not seen yet; a list of people with their
department, status and when (seen or confirmed date); Download (CSV with every person, status, kind and time); and Send
reminder (naming how many people it reaches) under the list, which sends one Nextcloud notification to every audience member who
has not confirmed, at most once a day per announcement. A person SHALL count as seen the first time the announcement was
on their screen, in the widget, on the banner or in its own view; recording it SHALL NOT delay the dashboard's first
render. Only managers SHALL read this (403 otherwise).

#### Scenario: 151 of 164 seen

- **GIVEN** "Nieuwe werkwijze Woo-verzoeken" was seen by 151 of 164 people and confirmed by 121 via the check and 7 via
  the x
- **WHEN** Femke opens Seen and confirmed
- **THEN** she sees 151 seen, 13 not yet seen, 128 confirmed (121 check, 7 x) and 36 not confirmed

#### Scenario: A reader cannot read the receipts

- **WHEN** Pieter requests the receipts of an announcement
- **THEN** the response is 403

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

### Requirement: An announcement has its own view (REQ-ANN-011)

Open on a widget item or on the banner SHALL open the announcement's view, a modal with its full text, its read row,
and, when the author allowed them, likes, comments and follow for its category (REQ-ANN-002, REQ-ANN-003). For a manager
it SHALL also offer Manage.

#### Scenario: Open an announcement

- **GIVEN** an announcement that allows comments
- **WHEN** Pieter chooses Open on it in the widget
- **THEN** a modal shows the full text, the check and the x, the like button, the comments and Follow "Privacy"

### Requirement: REQ-ANN-012 The announcements widget can show cards

With `content.display` `cards` the announcements widget SHALL show one card per announcement in a row of
`content.columns` (1 to 6, default 3), each with its category, title and lede, and a card SHALL open the
announcement's view. It shows no category filter and no read row.

#### Scenario: Three news cards
- **GIVEN** three announcements reach the reader and the widget has `display` "cards"
- **WHEN** the dashboard renders
- **THEN** three cards stand side by side, each with category, title and lede
- **AND** clicking a card opens that announcement

### Requirement: REQ-ANN-013 Compact announcement rows can be marked

The announcements widget's compact display SHALL, when the placement sets `content.itemLayout: 'marked'`, draw a
straight bar before each row in the colour `--announcements-row-mark-color` (else the primary colour) and keep each
title on one line, cut with an ellipsis. Without the option the compact display SHALL render as before. The `full` and
`cards` displays SHALL ignore the option.

#### Scenario: A marked news list

- **GIVEN** an announcements placement with `display: 'compact'` and `itemLayout: 'marked'`
- **WHEN** it lists two announcements
- **THEN** each row starts with a bar and its title stays on one line

#### Scenario: The default compact list

- **GIVEN** an announcements placement with `display: 'compact'` and no `itemLayout`
- **WHEN** it lists two announcements
- **THEN** no row carries a bar
