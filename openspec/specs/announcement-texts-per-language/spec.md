# announcement-texts-per-language Specification

## Purpose
An announcement's title and text have a value per language, in the shape of a widget text: the columns keep the
primary language, the other languages sit beside them, and every path shows the reader's language with the primary as
fallback.

## Requirements

### Requirement: An announcement's title and text are translatable (REQ-ATL-001)

An announcement's `title` and `body` MUST each hold a value per language, in the shape of a widget text
(nextcloud-vue REQ-TWT-001, launchpad REQ-WTL-001): a plain string, meaning the announcement's primary language
(REQ-ATL-003), or a map from language code to text. No other field of an announcement MUST be translatable: `category`
MUST stay one value, because it is the key readers follow (REQ-ANN-003) and the widget's category filter; `kind`,
`level`, `targetGroups`, dates and switches are not text. The read row, Open, Manage and every other label around an
announcement MUST stay Launchpad's own translated strings. Comments MUST NOT be translated.

#### Scenario: A news item in two languages

- **GIVEN** Femke writes "New way of working for Woo requests" in English (primary) and "Nieuwe werkwijze
  Woo-verzoeken" in Dutch, with a text in both
- **WHEN** she publishes it
- **THEN** the announcement MUST hold both titles and both texts, and one category "Information"

#### Scenario: The category is not a map

- **WHEN** a client sends `category: { en: 'Information', nl: 'Informatie' }`
- **THEN** the server MUST answer 400 naming `category`

@e2e exclude covered by AnnouncementTextsTest::testAStrayMapAndAMissingPrimaryTitleAreRefused (refused, the message starts with `category`) and AnnouncementControllerTest::testPublishingANoticeWithoutEndIsRefused (an InvalidArgumentException answers 400 with its message) (phpunit)

### Requirement: The column keeps the primary value and the map sits beside it (REQ-ATL-002)

The `title` and `body` columns of `oc_launchpad_announcements` MUST keep the primary language's value. A new nullable
JSON column `text_translations` MUST hold, per field, the whole language map including the primary entry; a map
with only the primary entry MUST be stored as the plain column value with no entry in `text_translations`.
`POST /api/announcements` and `PUT /api/announcements/{uuid}` MUST accept a plain string or a map for `title` and
`body`, and MUST refuse a map on any other field with 400 naming the field. The manager API
(`GET /api/announcements/manage`, the create and update responses) MUST return the map as sent; no client MUST see
`text_translations`. Every server reader of the `title` and `body` columns (lists, follow notifier, reminder, summary
mail, receipts) MUST keep working on the primary value without change, until it resolves per REQ-ATL-004.

#### Scenario: Round trip

- **GIVEN** an announcement with primary language `en`
- **WHEN** Femke saves `title: { en: 'Case system maintenance', nl: 'Onderhoud zaaksysteem' }`
- **THEN** the `title` column MUST hold "Case system maintenance", `text_translations` MUST hold
  `{"title":{"en":"Case system maintenance","nl":"Onderhoud zaaksysteem"}}`
- **AND** `GET /api/announcements/manage` MUST return the map as sent

@e2e exclude covered by AnnouncementTextsTest::testAMapIsStoredBesideThePrimaryColumn (phpunit)

#### Scenario: A plain string stays plain

- **WHEN** she saves `body` as a plain string
- **THEN** it MUST be stored in the column and returned unchanged, and `text_translations` MUST hold no `body`

@e2e exclude covered by AnnouncementTextsTest::testAPlainTextAndAPrimaryOnlyMapStayPlain (phpunit)

#### Scenario: The primary title is required

- **WHEN** she sends `title: { nl: 'Onderhoud' }` for an announcement whose primary language is `en`
- **THEN** the server MUST answer 400: the primary title is missing

@e2e exclude covered by AnnouncementTextsTest::testAStrayMapAndAMissingPrimaryTitleAreRefused and AnnouncementControllerTest::testPublishingANoticeWithoutEndIsRefused (the refusal answers 400) (phpunit)

### Requirement: The primary language is a field of the announcement (REQ-ATL-003)

Every announcement MUST carry its primary language in a `language` field (a base language code), and every plain
string text MUST mean that language's value. A new announcement MUST take the author's Nextcloud language unless the
form sends another. A migration MUST set `language` on every existing announcement to the instance's default language
(`default_language`, else `en`) once, so a later change of the instance default changes no announcement. Making
another language primary MUST move that language's value into the column, the old primary's value into the map, and
change `language`, in one write, so no text changes language. The manager API MUST return `language` and the list of
languages that hold a value.

#### Scenario: A new announcement takes the author's language

@e2e exclude covered by Vitest src/dialogs/__tests__/AnnouncementDialog.authorLanguage.spec.js: a Dutch author's new announcement has `nl` as the primary language of the form (a regional `nl-NL` reduces to `nl`, another author's language is followed, a stored announcement keeps its own); seen failing when `authorLanguage()` returned a fixed language.

- **GIVEN** Femke's Nextcloud language is Dutch
- **WHEN** she opens New announcement
- **THEN** Dutch MUST be the primary language of the form

#### Scenario: Changing the instance default changes nothing

- **GIVEN** an announcement stored before this change, migrated with `language` `nl`
- **WHEN** an administrator sets the instance default to English
- **THEN** its plain-string title MUST still be served as the Dutch value

@e2e exclude covered by AnnouncementTextsTest::testAPlainTextKeepsItsLanguage (phpunit): the plain title is served as the stored language's value, whatever the reader or default

#### Scenario: Make English primary

- **GIVEN** an announcement with `language` `nl`, title "Onderhoud" and an English title "Maintenance"
- **WHEN** Femke makes English primary
- **THEN** the column MUST hold "Maintenance", the map `{ nl: 'Onderhoud', en: 'Maintenance' }`, and `language` `en`

### Requirement: Every path shows the reader's language with the primary as fallback (REQ-ATL-004)

Every path that shows an announcement's title or text MUST resolve it to the reader's language, else the
announcement's primary language, else the first non-empty value (nextcloud-vue REQ-TWT-005). The reader's language
MUST be: for the Announcements widget, the own view, the notice banner and the first paint notices, the signed-in
user's Nextcloud language; for the notifications `announcement_published` and `announcement_reminder`, the
recipient's language when Nextcloud renders the notification, read from the announcement by its uuid, with the title
stored at send time when the announcement no longer exists; for the summary mail, the recipient's language; for the
Announcements tab list and Seen and confirmed with its CSV, the manager's language; on a kiosk screen, a public share,
the public start page and an embed, the language the page's dashboard was requested in by its own rule (REQ-WTL-003),
when the announcement has it, else its primary. Reader payloads MUST carry the resolved strings, the `language` shown
and `isFallback`, and MUST NOT carry the other languages. The edit dialog MUST receive the maps (REQ-ATL-002).

#### Scenario: Pieter reads in English, then in Dutch

- **GIVEN** the maintenance notice has an English (primary) and a Dutch title and text
- **AND** Pieter's Nextcloud language is English
- **WHEN** he opens his dashboard
- **THEN** the banner MUST show the English title and text
- **WHEN** his language is set to Dutch (`occ user:setting pieter core lang nl`) and he reloads
- **THEN** the banner, the widget item, the own view and the first paint MUST show the Dutch title and text, and the
  read row MUST read "Gelezen"

#### Scenario: A missing translation falls back per field

- **GIVEN** a news item with an English (primary) title and text and only a Dutch title
- **WHEN** Ines, in Dutch, opens it
- **THEN** she MUST see the Dutch title and the English text

#### Scenario: A reminder in the reader's language
@e2e exclude covered by tests/Unit/Service/AnnouncementTextsTest.php::testAReminderNamesTheAnnouncementInTheRecipientsLanguage (phpunit): the Notifier prepares the reminder with the shipped l10n/nl.json for a Dutch recipient ('Bevestig dat je dit hebt gelezen: Onderhoud') and English for an English one ('Please confirm you have read: Maintenance')

- **GIVEN** Femke sends a reminder for an announcement with an English and a Dutch title
- **THEN** Pieter, in Dutch, MUST get "Bevestig dat je dit hebt gelezen: <Dutch title>" and Jan, in English, "Please
  confirm you have read: <English title>"

#### Scenario: A public share asks for German

- **GIVEN** a dashboard with an Announcements widget, shared publicly, and an announcement in English (primary) and
  Dutch
- **WHEN** a browser that asks for German opens the share
- **THEN** the announcement MUST show in English and the payload MUST hold no Dutch title or text

### Requirement: The demo seed writes announcement texts per language (REQ-ATL-005)

`occ launchpad:demo:load` MUST write each seed announcement's `title` and `body` the way it writes widget texts
(launchpad#2816): without `--lang`, as a map of the seed's primary language and every `<seed>.<lang>.json` that
translates them, with `language` the seed's primary language; with `--lang=<x>`, as plain strings in `<x>` with
`language` `<x>`. The category MUST stay one value: translated as a whole under `--lang=<x>`, the seed's primary value
without `--lang`. zuiddrecht-boards and frankendesk-boards MUST ship Dutch strings for every announcement title and
non-empty text.

#### Scenario: zuiddrecht-boards without --lang

- **WHEN** an administrator runs `occ launchpad:demo:load --seed zuiddrecht-boards`
- **THEN** "Case system maintenance on Saturday, 08:00 to 12:00" MUST be stored with an `en` and an `nl` title and
  `language` `en`
- **AND** pieter, in English, MUST see the English banner, and in Dutch the Dutch one

@e2e exclude covered by DemoSeedServiceTest::testAnnouncementTextsAreWrittenPerLanguage (phpunit)

#### Scenario: frankendesk-boards with --lang=nl

- **WHEN** an administrator runs `occ launchpad:demo:load --seed frankendesk-boards --lang=nl`
- **THEN** every announcement MUST be stored with plain Dutch texts and `language` `nl`

@e2e exclude covered by DemoSeedServiceTest::testAnnouncementTextsAreWrittenPerLanguage (phpunit)

### Requirement: Feed items stay in their own language (REQ-ATL-006)

Items of the news widget's RSS and Atom feeds (`news-widget`, `oc_launchpad_feed_cache`) are not announcements and
MUST be shown in the feed's own language, as the source publishes them; they MUST NOT be stored or served as maps. An
announcement written for a website category (for example "zuiddrecht.nl") MUST be an ordinary, translatable
announcement.

#### Scenario: A Dutch feed for an English reader

- **GIVEN** a news widget reading a Dutch RSS feed
- **WHEN** Jan, in English, opens the dashboard
- **THEN** the headlines MUST show in Dutch, as the feed has them

@e2e exclude covered by tests/Unit/Service/NewsWidgetServiceTest.php::testFeedItemsAreNeverLanguageMaps (phpunit; the feed read takes no reader language, so a Dutch item is served as written to every reader)

### Requirement: The category reads in the reader's language (REQ-ATL-007)

An announcement's `category` column MUST stay one value: the key a news widget filters on, a reader follows and an
author types. Its names per language MAY sit beside it in `text_translations` under `category`. A reader's payload
MUST carry `categoryLabel`: the name in the reader's language, else the primary's, as long as the stored names still
hold the column's value; otherwise the column as written. Every place that shows the category to a reader MUST show
`categoryLabel`, and every place that filters or follows MUST keep using `category`. The demo seed MUST write the names
of every language it ships, and an announcement saved through the editor MUST keep them.

#### Scenario: kvk-boards in every language
@e2e exclude covered by tests/Unit/Service/DemoSeedAnnouncementEndTest.php::testTheCategoryGetsItsNamesPerLanguage (phpunit): the seeded column keeps 'Handelsregister' (what following matches), an English reader's label is 'Trade register', and the shipped kvk-boards.json / kvk-boards.en.json carry that category and name

- **GIVEN** `kvk-boards.json` with an announcement in category "Handelsregister" and `kvk-boards.en.json` mapping it to
  "Trade register"
- **WHEN** an administrator runs `occ launchpad:demo:load --seed kvk-boards`
- **THEN** the column MUST read "Handelsregister" and a reader in English MUST see "Trade register" on the news card
- **AND** following the category MUST still follow "Handelsregister"

#### Scenario: An author renames the category

- **GIVEN** that announcement, whose author changes its category to "Registratie"
- **WHEN** a reader in English opens it
- **THEN** the card MUST show "Registratie", not the stale English name

@e2e exclude covered by AnnouncementTextsTest::testTheCategoryReadsInTheReadersLanguage (phpunit): after the change to Registratie an English reader gets Registratie
