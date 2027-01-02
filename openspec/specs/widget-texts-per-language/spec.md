---
status: done
---

# widget-texts-per-language Specification

## Purpose

A dashboard has one widget tree. Every widget text a reader sees holds a value per language of the dashboard, edited
in the widget window and shown in the reader's language with the primary language as fallback. This specification
defines LaunchPad's storage of those values, the reader's language on every render path, the fold of the former
per-language tree copies, their retirement, the Languages tab and the versions.

## Requirements

### Requirement: A widget text is stored per language in the one tree (REQ-WTL-001)

Every placement text that a reader sees MUST be stored in the one widget tree, with a value per language of the
dashboard, in the shape of nextcloud-vue REQ-TWT-001: a plain string (the primary language's value) or a language map.
A translatable path inside `content` MUST hold the map in place. The column texts `customTitle`, `tileTitle` and
`acknowledgementPrompt` MUST keep the primary language's value in their column and the text's whole language map in
the placement's `text_translations` JSON column, keyed by field then language; a text with only its primary value is
stored as the plain column value. The placement API (read, create, update,
batch, MCP) MUST present and accept one shape for every such field: a plain string or a map; the server MUST split
and join the column texts, so no client sees `text_translations`. A map MUST only be accepted on a translatable path;
a map on any other path MUST be refused with 400.

#### Scenario: A title in two languages round-trips

- **GIVEN** Sanne's dashboard has Dutch (primary) and English
- **WHEN** she saves a live data widget with `customTitle: { nl: 'Wachttijd KCC', en: 'KCC waiting time' }`
- **THEN** `custom_title` MUST hold "Wachttijd KCC", `text_translations` MUST hold
  `{"customTitle":{"nl":"Wachttijd KCC","en":"KCC waiting time"}}`
- **AND** reading the placement MUST return the map as sent

@e2e exclude covered by WidgetPlacementTextTranslationsTest::testTitleInTwoLanguagesRoundTrips (phpunit)

#### Scenario: A plain string stays a plain string

- **GIVEN** the same dashboard
- **WHEN** she saves a text widget with `content.text` as a plain string
- **THEN** it MUST be stored and returned unchanged

@e2e exclude covered by tests/Unit/Service/PlacementUpdaterTest.php::testAPlainContentTextStaysAPlainString (phpunit)

#### Scenario: A map on a URL is refused

- **WHEN** a client sends `content.url` as `{ nl: '...', en: '...' }` on a link button
- **THEN** the server MUST answer 400 naming the field

@e2e exclude covered by tests/Unit/Controller/WidgetApiControllerRuleMatchTest.php::testAMapOnAUrlIsRefusedNamingTheField (phpunit)

### Requirement: The primary language is the primary variant (REQ-WTL-002)

The dashboard's primary language MUST be the `languageCode` of its primary translation row (REQ-DASH-038), and every
plain string text MUST mean that language's value. Every dashboard payload (workspace, kiosk, share, embed) MUST
carry `primaryLanguage` and `availableLanguages`. Promoting another language to primary (REQ-DASH-043) MUST first
rewrite every plain string text of the dashboard to a one-entry map keyed by the old primary, in the same transaction,
so no text changes language.

#### Scenario: Promotion keeps every text in its language

- **GIVEN** a dashboard with Dutch (primary) and English, a header titled by the plain string "Welkom"
- **WHEN** Sanne makes English primary
- **THEN** the header's title MUST be `{ nl: 'Welkom' }`, an English reader MUST still see "Welkom" (fallback) and a
  Dutch reader "Welkom"

@e2e exclude covered by tests/Unit/Service/PlacementTextsTest.php::testAfterPromotionEveryReaderStillReadsThePinnedText (phpunit)

### Requirement: Every render path shows the reader's language with the primary as fallback (REQ-WTL-003)

Every path that renders a dashboard MUST resolve each translatable text to the reader's language, else the primary,
else the first non-empty value (nextcloud-vue REQ-TWT-005). The reader's language MUST be: in the workspace and
quick search the signed-in user's Nextcloud language; in the first paint shell the same, resolved on the server; on a
kiosk screen `?lang=` on the kiosk link, else the primary; on a public share and the public start
page `?lang=`, else the browser's `Accept-Language`, else the primary; in an embed `?lang=` on the embed URL, else
the embedding page's language as the SDK passes it, else the primary; in a scheduled export the export's language,
else the owner's; in MCP the calling user's language. Public, kiosk and embed payloads MUST be resolved on the server
and MUST NOT contain the other languages. The workspace payload MUST contain the maps, so the owner can edit them.
The note "Shown in the primary language" (REQ-LANGUI-002) MUST appear when the dashboard has no text in the reader's
language at all, and MUST NOT appear for a single missing field.

#### Scenario: Reader in English

- **GIVEN** Jan's Nextcloud language is English and the dashboard has Dutch (primary) and English
- **WHEN** he opens it
- **THEN** every widget text with an English value MUST show it, and every text without one MUST show the Dutch value

#### Scenario: Public share in German

- **GIVEN** the same dashboard shared publicly, opened by a browser that asks for German
- **THEN** every text MUST show the Dutch value, the payload MUST hold no English strings, and the page MUST say it is
  shown in the primary language

#### Scenario: Kiosk screen in English

- **GIVEN** a kiosk screen opened with `?lang=en`
- **THEN** the screen MUST show the English values and fall back per field to Dutch

#### Scenario: First paint matches the mounted card

- **GIVEN** Jan in English and a widget whose `customTitle` has both values
- **THEN** the first paint shell MUST print the English title, the same one the mounted card shows

#### Scenario: A card inside a container

- **GIVEN** a container whose child placements (keyed by `type`, such as a `stat` card) hold their texts per language
- **WHEN** Jan opens the dashboard in English
- **THEN** each child MUST show its English texts, resolved by the child's own type, as a top-level card of that type does

#### Scenario: A launcher tile's own title

- **GIVEN** a tile whose name is kept in the placement's `tileTitle` column as `{"en": "Chat", "nl": "Chatten"}` and whose content has no title
- **WHEN** Jan opens the dashboard in Dutch, as a link tile, an app tile, a legacy inline tile or a tile inside a container
- **THEN** the tile MUST show "Chatten", never the language map as text, and a container MUST sort and name the tile by that text

### Requirement: The per-language tree copies are folded into the one tree (REQ-WTL-004)

A repair step, also available as `occ launchpad:languages:fold [--dry-run]`, MUST fold every non-primary translation
row's `widgetTreeJson` into the live placements: match each copied placement by `id`, then by `uuid`; for every
translatable path whose copied text is non-empty and differs from the live primary value, set it as that language's
value. A copied placement with no live match MUST be appended to the one tree as a hidden placement
(`isVisible = 0`) at the end, with its texts under that language and marked `content.foldedFrom` so a second run
finds it, and MUST be named in the fold report (dashboard
uuid, language, widget type, title). The primary row's copy MUST be ignored. The fold MUST be idempotent, MUST lose no
text, MUST write one report line per dashboard with counts (texts folded, widgets appended hidden) and MUST leave the
rows' `widgetTreeJson` in place until REQ-WTL-005 drops the column.

#### Scenario: Differing texts become per-language values

- **GIVEN** a dashboard whose English row copy has the header titled "Welcome" where the live primary says "Welkom"
- **WHEN** the fold runs
- **THEN** the header's title MUST be `{ nl: 'Welkom', en: 'Welcome' }`

@e2e exclude covered by LanguageFoldTest::testDifferingTextsFoldOnce (phpunit)

#### Scenario: Identical texts add nothing

- **GIVEN** a copy whose texts equal the live ones
- **THEN** the live placements MUST be unchanged and the report MUST say 0 texts folded

@e2e exclude covered by LanguageFoldTest::testIdenticalTextsAddNothing (phpunit)

#### Scenario: A widget only in the English copy

- **GIVEN** the English copy holds a text widget that the live tree does not
- **THEN** it MUST be appended hidden with `content.text` as `{ en: '...' }` and the report MUST name it

@e2e exclude covered by LanguageFoldTest::testUnmatchedWidgetIsAppendedHidden (phpunit)

#### Scenario: Second run

- **WHEN** the fold runs again
- **THEN** nothing MUST change and the report MUST say so

@e2e exclude covered by LanguageFoldTest::testDifferingTextsFoldOnce and LanguageFoldTest::testUnmatchedWidgetIsAppendedHidden (phpunit): the second foldAll() reports 0 folded and 0 appended and adds no placement

### Requirement: widgetTreeJson is retired with a compatibility window (REQ-WTL-005)

From this release, every read of a translation variant MUST omit `widgetTreeJson`, and `POST` or `PUT` on
`/api/dashboards/{uuid}/translations[/{lang}]` with `widgetTreeJson` MUST answer 410 with a message that widget texts
are edited per language in the widget window. `copyFrom` MUST copy name and description only. The column
`widget_tree_json` MUST be dropped by a migration in the following release, after the fold of REQ-WTL-004 has run.

#### Scenario: A write with a tree is refused

- **WHEN** a client sends `PUT /api/dashboards/{uuid}/translations/nl` with `widgetTreeJson`
- **THEN** the server MUST answer 410 and change nothing

@e2e exclude covered by DashboardTranslationApiControllerGuardsTest::testAWidgetTreeIsRetired (phpunit)

#### Scenario: A read has no tree

- **WHEN** `GET /api/dashboards/{uuid}/translations` is called
- **THEN** no variant MUST carry `widgetTreeJson`

@e2e exclude covered by DashboardTranslationTest::testJsonSerialize (phpunit; DashboardTranslationService::listVariantsWithCompleteness answers each variant's jsonSerialize)

### Requirement: The Languages tab shows how complete each language is (REQ-WTL-006)

The Languages tab of the dashboard settings (board `launchpad/LpDashboardSettings`, panel "Ook: het tabblad
Talen") MUST list every language with its name and description fields, mark the primary, and show per language
"n of m widget texts, k fall back to <primary>" from the server's `textsFilled` and `textsTotal`
(`GET /api/dashboards/{uuid}/translations`), where m counts the translatable fields with a non-empty primary value.
The primary MUST read "All m widget texts filled". An empty name or description of a non-primary language MUST show
the primary value as placeholder. "Add language" MUST create an empty variant (no copy), with the note that readers
in that language see the primary until the texts are filled. "Remove language" MUST confirm that it also removes
that language's widget texts, then remove them from every placement in the same transaction. The tab MUST say that
widget texts are translated in the widget window. The tab MUST NOT edit widget texts itself.

#### Scenario: Completeness

- **GIVEN** a dashboard with 14 translatable texts filled in Dutch (primary) and 9 of them in English
- **WHEN** Sanne opens Languages
- **THEN** English MUST read "9 of 14 widget texts, 5 fall back to Dutch" and Dutch "All 14 widget texts filled"

#### Scenario: Remove a language

- **WHEN** she removes English and confirms
- **THEN** no placement MUST hold an `en` value any more and English MUST leave the list

### Requirement: Per-language values are part of the one versioned tree (REQ-WTL-007)

Because every per-language value lives in a placement, a draft of edit mode, an automatic or named version
(REQ-VERS-010) and a restore (REQ-VERS-005) MUST cover every language at once. The version snapshot MUST also carry
`translations[]` (language, name, description, primary) so a restore brings the names back. Nothing language-specific
MUST be drafted, versioned or published separately from the tree; `publication-is-a-version` publishes one tree that
every reader sees in their language.

#### Scenario: Restore brings back both languages

- **GIVEN** a version in which a header had `{ nl: 'Welkom', en: 'Welcome' }` and English was later removed
- **WHEN** Sanne restores that version
- **THEN** the header MUST hold both values again and English MUST be listed again

@e2e exclude covered by DashboardVersionTextsTest::testRestoreKeepsBothLanguages (the placement keeps both values) and DashboardSnapshotTranslationsTest::testRestoringPutsBackEveryLanguage (the variant is listed again) (phpunit)

### Requirement: Launchpad's own widgets declare their translatable fields (REQ-WTL-008)

Next to nextcloud-vue's list (REQ-TWT-006), launchpad's registry MUST declare: live data tile `title`, `unit`,
`caption`, `fields[].label`; app or link tile `tileTitle`; search `placeholder`; tabs `title`, `tabs[].title`;
stats block `label`, `caption`; announcement `title`, `body`; acknowledgement `acknowledgementPrompt`; attention,
people, clock, weather, calendar, files, map, video, assistant and `nc-widget` only their `customTitle`. Each
launchpad form MUST edit those fields through `CnTranslatableTextField`.

#### Scenario: The registry test lists every path

- **WHEN** the widget registry completeness test (REQ-WDG-023) runs
- **THEN** every launchpad type MUST declare `translatable` (an empty array when it has only the title) and every
  declared path MUST be edited by the shared field in its form

@e2e exclude covered by src/constants/__tests__/widgetRegistry.translatable.spec.js (vitest)
