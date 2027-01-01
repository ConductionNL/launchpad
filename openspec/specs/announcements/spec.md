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
A new announcement's "Show until" MUST start 30 days after the moment the form opens. Whenever the confirm button is
disabled, the form MUST show why next to it ("Title is required", or the end-time problem) and reference that text from
the button with `aria-describedby`. "Confirm before" MUST be labelled optional.

#### Scenario: News for one group

- **GIVEN** Karin holds the announcements setting
- **WHEN** she publishes "Inloopspreekuur privacy" in category "Privacy" for group "Medewerkers", shown until Friday 17:00
- **THEN** Pieter, a member of "Medewerkers", sees it in his Announcements widget
- **AND** Sanne, who is not a member, does not see it and gets 404 when she requests it by id

#### Scenario: Reader cannot author

- **GIVEN** Pieter is not an administrator and does not hold the announcements setting
- **WHEN** he sends `POST /api/announcements`
- **THEN** the response is 403

@e2e exclude covered by AnnouncementControllerTest::testAReaderCannotAuthor (phpunit)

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

#### Scenario: Title and text are enough to publish

- **GIVEN** Karin opens "New announcement" on 1 December 09:00
- **THEN** "Show until" reads 31 December 09:00
- **AND** next to the disabled Publish stands "Title is required"
- **WHEN** she types a title and a text
- **THEN** Publish is enabled

@e2e exclude Unit: vitest src/components/Announcements/__tests__/announcements.spec.js

#### Scenario: A cleared end time is named next to Publish

- **GIVEN** Karin clears "Show until"
- **THEN** Publish is disabled and "Choose until when the announcement shows" stands next to it

@e2e exclude Unit: vitest src/components/Announcements/__tests__/announcements.spec.js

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

@e2e exclude covered by AnnouncementFollowNotifierTest::testOnlyTargetedFollowersAreToldOnce and NotifierTest (announcement_published subject case) (phpunit)

### Requirement: Authors preview before publishing (REQ-ANN-004)

The editor MUST offer a preview that renders the announcement with the same component readers see, as a card for news and as a banner for a notice, together with the number of people the targeting reaches. Publishing MUST be a separate action after the preview.
"Preview as" MUST offer the people the targeting reaches (everyone on the instance without target groups), searched by
name or user id through `GET /api/announcements/people`, which only announcement authors may call; the sharing limits
of the dashboard share picker MUST NOT narrow it.

#### Scenario: Preview a notice

- **GIVEN** Karin writes a notice "Onderhoud zaaksysteem zaterdag 08:00 tot 12:00" for group "Burgerzaken"
- **WHEN** she chooses "Preview"
- **THEN** she sees the warning banner as readers will and "Reaches 42 people"
- **AND** nobody else sees it until she chooses "Publish"

#### Scenario: Preview as finds a person on an instance that restricts sharing

- **GIVEN** sharing is limited to group members and Karin's announcement has no target groups
- **WHEN** she types "san" under "Preview as"
- **THEN** Sanne de Vries is offered, and "Check" says whether she sees the announcement

@e2e exclude Needs announcement authors and several users on the instance; pinned by announcements.spec.js, AnnouncementServiceTest and AnnouncementControllerTest.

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

@e2e exclude covered by src/dialogs/__tests__/AnnouncementDialog.edit.spec.js 'asks to discard unsaved changes on Cancel or Escape, and keeps the form on Keep editing' (vitest)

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

@e2e exclude covered by AnnouncementReadControllerTest::testReceiptsAreTheAuthorsReport (phpunit)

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

### Requirement: Compact announcements can draw marked rows (REQ-ANN-013)
With `itemLayout: 'marked'` each row SHALL start with a straight 4px bar in `--cn-announcements-row-mark-color`, else
`--announcements-row-mark-color`, else the primary colour. A placement sets the colour through `styleConfig.cssVars`.

#### Scenario: a placement colours the bar
- GIVEN a compact announcements placement with `itemLayout: 'marked'`
- AND `styleConfig.cssVars` `{"--cn-announcements-row-mark-color": "#ff9300"}`
- WHEN the widget renders
- THEN each row's bar is #ff9300

#### Scenario: no colour set
- GIVEN the same placement without the variable
- THEN each row's bar has the primary colour

### Requirement: A news card is a framed article with its title as the control

In `display: 'cards'` the announcements widget SHALL draw each item as an `<article>` whose title is the only button;
a click anywhere on the card SHALL open the item, and in preview mode nothing opens.

#### Scenario: A reader opens a news card

- **GIVEN** an announcements widget with `display: 'cards'`
- **WHEN** the reader clicks the card or tabs to its title and presses Enter
- **THEN** the item opens in the announcement view
- **AND** the card's category chip is part of the card, not of a button's name

### Requirement: News cards can drop their picture band

The announcements widget with `display: 'cards'` SHALL draw a picture band with the category chip on each card unless
`content.cardMedia` is `false`. With `cardMedia: false` a card SHALL show the category chip, title, lede and the
publish day in its body, without a picture band.

#### Scenario: Default cards keep the picture band

- **GIVEN** an announcements widget with `display: 'cards'` and no `cardMedia`
- **WHEN** it renders
- **THEN** every card opens with the picture band holding the category chip

#### Scenario: Cards without a picture band

- **GIVEN** an announcements widget with `display: 'cards'` and `cardMedia: false`
- **WHEN** it renders
- **THEN** no card has a picture band
- **AND** each card shows its category chip above the title and its publish day under the lede

### Requirement: A news card can name its author in the meta line

The reader payload SHALL carry `authorName`, the author's display name, or null when the author is unset or the
account no longer exists. With `content.cardMetaAuthor` the announcements widget SHALL show a meta line "day · author"
under every card, with or without a picture band. Without it the widget SHALL show the day only, and only under a card
without a picture band.

#### Scenario: Default shows the day only

- **GIVEN** a cards placement with `cardMedia: false` and no `cardMetaAuthor`
- **WHEN** an item written by Iris Brouwer renders
- **THEN** its meta line shows the day without the author

#### Scenario: The option adds the author, also under a picture band

- **GIVEN** a cards placement with `cardMetaAuthor: true`
- **WHEN** an item published today by Iris Brouwer renders
- **THEN** its meta line reads "vandaag · Iris Brouwer"
- **AND** an item without an author name shows the day only

### Requirement: Yesterday can read with its time

With `content.yesterdayWithTime` the widget SHALL name an item published the day before today as the locale's word for
yesterday followed by the time. Without it, yesterday SHALL read as its weekday, as before.

#### Scenario: Yesterday with the time

- **GIVEN** a placement with `yesterdayWithTime: true` and the nl-NL locale
- **WHEN** an item was published yesterday at 17:20
- **THEN** its day reads "gisteren 17:20"

#### Scenario: Default keeps the weekday

- **GIVEN** a placement without `yesterdayWithTime`
- **WHEN** an item was published yesterday, a Sunday
- **THEN** its day reads "zondag"

### Requirement: A seeded announcement can carry its publication time

A demo seed announcement with `publishedDaysAgo` of 1 or more SHALL be published at `publishedAtTime` (HH:MM) on that
day, in `timezone` when it names a valid zone, else in the server's zone. Today and an invalid time SHALL keep the
current time.

#### Scenario: Yesterday at 17:20 Amsterdam time

- **GIVEN** a seed announcement with `publishedDaysAgo: 1`, `publishedAtTime: "17:20"`, `timezone: "Europe/Amsterdam"`
- **WHEN** the seed runs
- **THEN** the announcement is published yesterday at 17:20 Europe/Amsterdam

@e2e exclude covered by DemoSeedAnnouncementEndTest::testAPastDayTakesItsPublishedTime (phpunit)

### Requirement: A news placement can leave out categories

The announcements widget SHALL leave out every news item whose category is listed in `content.excludeCategories`,
before `content.limit` is applied. Without `excludeCategories` the widget SHALL show every category.

#### Scenario: Default shows every category

- **GIVEN** an announcements widget without `excludeCategories`
- **WHEN** it renders news in the categories Facilitair and Privacy
- **THEN** both items are shown

#### Scenario: Excluded category is skipped and the limit is filled from the rest

- **GIVEN** an announcements widget with `excludeCategories: ["Facilitair"]` and `limit: 1`
- **WHEN** the newest item is in Facilitair and the next one in Privacy
- **THEN** the widget shows only the Privacy item

### Requirement: A placement can set the height of the announcement cards' image band

An announcements placement shown as cards SHALL draw each card's image band at `--cn-announcements-card-media-height`
when the placement's `styleConfig.cssVars` sets it, and at 150px otherwise.

#### Scenario: Height set

- **GIVEN** an announcements placement with `display: 'cards'` and `--cn-announcements-card-media-height: 174px`
- **WHEN** the page renders
- **THEN** each card's image band is 174px high

#### Scenario: Default image band unchanged

- **GIVEN** an announcements placement with `display: 'cards'` and no such variable
- **WHEN** the page renders
- **THEN** each card's image band is 150px high, as before

### Requirement: A card can show only the first sentence of its lede

An announcements placement with `display` `cards` and `content.ledeFirstSentence` `true` SHALL show on each card only
the first sentence of the announcement's body. Without it a card SHALL show the whole body, as before.

#### Scenario: First sentence only

- **GIVEN** a cards placement with `ledeFirstSentence` `true` and an announcement whose body is "Extra afspraken voor starters. Wie wil meedraaien meldt zich."
- **WHEN** the widget renders
- **THEN** the card's lede reads "Extra afspraken voor starters."

#### Scenario: Default lede unchanged

- **GIVEN** a cards placement without `ledeFirstSentence`
- **WHEN** the widget renders
- **THEN** the card's lede is the whole body

### Requirement: An announcements placement can hide its filter toolbar
The announcements widget's full display MUST hide its toolbar (category filter and Manage) when the placement content
sets `showFilter: false`, and MUST show it when the key is absent or true. The cards keep their read row.

#### Scenario: A placement fixed on one category
- GIVEN an announcements placement with `category: "Announcement"`, `limit: 1` and `showFilter: false`
- WHEN a reader opens the dashboard
- THEN the placement shows one announcement card with its read row
- AND no category filter or Manage button

### Requirement: A seeded announcement can ask for a read confirmation
A demo seed announcement MAY carry `requiresConfirmation: 1` and `confirmBeforeDays: <n>`; the loader MUST store the
requirement and a deadline n whole days after loading. Without them the announcement asks for no confirmation.

#### Scenario: The zuiddrecht Today page after loading the demo
- GIVEN an administrator ran `occ launchpad:demo:load`
- WHEN Pieter opens Today
- THEN the top right shows the Woo announcement as a card with Read, the x, its deadline and Open
- AND no blocking acknowledgement prompt and no "item to acknowledge" pill
- AND the News list does not repeat the announcement

@e2e exclude Unit: phpunit tests/Unit/Service/DemoSeedIntegrityTest.php::testZuiddrechtTodayShowsTheAnnouncementCard

### Requirement: A news card can name its category in the meta line

With `content.cardCategory: "meta"` the announcements widget SHALL draw no category chip on a card and SHALL start the
card's meta line with the category, followed by the day (and the author under `cardMetaAuthor`), with or without a
picture band. Without the option, or with `"chip"`, the category SHALL stay in its chip as before.

#### Scenario: Default keeps the chip

- **GIVEN** a cards placement with `cardMedia: false` and no `cardCategory`
- **WHEN** an item in category "Facilitair" renders
- **THEN** the card shows a "Facilitair" chip and its meta line shows the day only

#### Scenario: The category opens the meta line

- **GIVEN** a cards placement with `cardCategory: "meta"`
- **WHEN** an item in category "Communicatie" published on 25 November renders
- **THEN** the card shows no chip
- **AND** its meta line reads "Communicatie · 25 november"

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
- **GIVEN** an administrator loaded the zuiddrecht seed
- **WHEN** a member of the employees group opens "Zuiddrecht intranet"
- **THEN** the 8-column card at the top left shows the Woo announcement with its read row
- **AND** no widget acknowledgement prompt is drawn for it

@e2e exclude covered by tests/Unit/Service/DemoSeedScenarioFactsTest.php::testTheIntranetShowsTheWooAnnouncementAsOneFramedCard (phpunit: the seeded Zuiddrecht intranet holds one 8-column, single-display announcements card framed as an announcement, without a title row, over the seeded Woo announcement that asks for its own confirmation). Where the card is drawn and that no prompt shows needs a loaded seed in a browser and is not tested.

### Requirement: The single card has a small size for a three-row card (REQ-ANN-016)

With `content.cardSize: "small"` the single display (REQ-ANN-014) SHALL draw the card as board LpToday does: no Required
chip, a 17px title, "Read" on the check and "Open" on the view button, the deadline (and for a manager the confirmed
count) without the "check and x both count as read" note, and an 8px rhythm. Its read row SHALL fit inside a card three
grid rows high. Without the key the card SHALL stay as REQ-ANN-014 draws it.

#### Scenario: Pieter confirms on Today
- **GIVEN** Today's announcement placement has `display: "single"`, `cardSize: "small"` and category "Announcement"
- **WHEN** Pieter opens Today at 1920px
- **THEN** the card shows the Announcement chip, the author and time, the title, the text and Read, the x, the deadline
  and Open, all inside the card

@e2e exclude Unit: vitest src/components/Widgets/Renderers/__tests__/AnnouncementsWidget.single.spec.js; compdiff LpToday

### Requirement: An announcement has several categories (REQ-ANN-020)

An announcement MUST be able to carry several categories, each 1 to 64 characters, at most 10, without doubles. The API
MUST take them as `categories` (a list of names) and MUST keep taking the older single `category`, which becomes a list
of one; it MUST refuse a `categories` value that is not a list of names, or holds more than 10, with HTTP 400. The API
MUST answer `categories` beside `category`, which holds the first category. An announcement stored before this
requirement MUST read its single category as a list of one. The form MUST offer the categories already in use as a
multi-select and MUST take a new category typed in. Followers of any of an announcement's categories MUST be notified
once. A widget filtered on a category MUST show an announcement that has that category among others; a placement's
excluded categories MUST hide an announcement only when every category it has is excluded.

#### Scenario: Two categories, one typed new

- **GIVEN** announcements already use the category "Privacy"
- **WHEN** Karin picks "Privacy" and types "ICT" in the Categories field, presses Enter and publishes
- **THEN** the announcement is stored with `categories` ["Privacy", "ICT"] and `category` "Privacy"
- **AND** its card shows "Privacy, ICT"

@e2e exclude covered by src/dialogs/__tests__/AnnouncementDialog.categories.spec.js 'offers Privacy, takes the typed ICT and sends both with Privacy first' and 'lets the category picker take a typed name' (vitest, mutation-checked: dropping the known categories from the options or the picker's `taggable` fails them) and AnnouncementInputTest::testSeveralCategoriesAreStoredAsAList (phpunit, the stored `categories` list with the first as `category`)

#### Scenario: Followers of either category are told

- **GIVEN** Pieter follows "Privacy" and Sanne follows "ICT"
- **WHEN** an announcement for everyone with categories "Privacy" and "ICT" is published
- **THEN** Pieter and Sanne each get one notification

@e2e exclude covered by AnnouncementFollowNotifierTest::testFollowersOfEveryCategoryAreTold (phpunit)

#### Scenario: An older announcement keeps its category

- **GIVEN** an announcement stored with only `category` "HR"
- **WHEN** the migration has run and a manager opens it
- **THEN** its categories read ["HR"]

@e2e exclude covered by AnnouncementInputTest::testAnOlderRowReadsItsCategoryAsAList (phpunit)
