---
status: done
---

# Attention feed specification

## Purpose

The attention feed is the "First today" list on a start page: what needs the employee's attention today, from all their apps, in one ranked list with a link into each app. An app says what needs attention in one data file. LaunchPad reads the files, the browser counts as the signed-in user, and the widget shows the result. A count that could not run is shown as failed, never as "nothing to do".

The contract and the reasons behind it are in `openspec/changes/cross-app-attention-feed/design.md`.

## Requirements

### Requirement: REQ-ATT-001 An app declares its attention items in a file

An app MAY ship `appinfo/attention.json`. LaunchPad MUST read that file for every app that is enabled for the signed-in user, and for no other app. LaunchPad MUST NOT require a PHP class, an interface or a registration call from the app.

The file MUST be a JSON object with `version: 1` and `items`, a list of at most 10 items. Each item MUST have:

- `id`: lower-case letters, digits and hyphens, unique within the file;
- `title`, `reason` and `action.label`: non-empty English source strings. `reason` MAY contain `{value}`, the count;
- `source.register` and `source.schema`: OpenRegister slugs;
- `source.filter`: optional, a FLAT object. A value is a string, number, boolean or a list of those. An operator is part of the key (`"deadline[lt]"`). A nested object as a value is invalid;
- `action.path`: a path inside the declaring app, starting with `/`, with no `..`, no `//`, no `?` and no `#`.

Each item MAY have `severity` (`error`, `warning` or `info`, default `info`), `op` (`gt`, `gte`, `lt`, `lte`, `eq` or `neq`, default `gt`) and a numeric `value` (default `0`).

LaunchPad MUST translate `title`, `reason` and `action.label` with the declaring app's own translations, in the user's language.

A file that is not valid MUST NOT take the feed down. The app MUST be reported under `invalid` with a reason, its valid items MUST NOT be offered in part, and every other app MUST still be offered.

#### Scenario: An app with a declaration is offered
- GIVEN dossiq is enabled for Pieter and ships `appinfo/attention.json` with the item `cases-past-deadline`
- WHEN Pieter's browser asks `GET /api/attention/sources`
- THEN the answer MUST hold one source with `appId: "dossiq"`, the app's display name, the item's id, its translated title, reason and action label, its source, `op: "gt"`, `value: 0` and `action.path: "/apps/dossiq/cases"`

@e2e exclude Needs an app that ships the file; no app does until the app lanes add it, and this change touches LaunchPad only. Pinned by AttentionSourceServiceTest::testAnEnabledAppWithADeclarationIsOffered, which reads a real file from a real app folder.

#### Scenario: An app that is not installed or declares nothing does not appear
- GIVEN pipelinq is not installed, and the Files app is enabled and ships no `appinfo/attention.json`
- WHEN the sources are collected
- THEN neither MUST appear under `sources`
- AND neither MUST appear under `invalid`

@e2e exclude covered by AttentionSourceServiceTest::testAnAppWithoutTheFileDoesNotAppear (phpunit)

#### Scenario: An app that is disabled for this user does not appear
- GIVEN decidiq is enabled only for the group "bestuur" and Pieter is not in it
- WHEN Pieter's sources are collected
- THEN decidiq MUST NOT appear

@e2e exclude covered by AttentionSourceServiceTest::testOnlyAppsEnabledForTheUserAreRead (phpunit): only IAppManager::getEnabledAppsForUser is read

#### Scenario: A broken declaration is reported and the others still work
- GIVEN dossiq ships a valid file and learniq ships a file whose filter nests an operator (`"deadline": {"lt": "@today"}`)
- WHEN the sources are collected
- THEN dossiq's item MUST be under `sources`
- AND learniq MUST be under `invalid` with a reason that names the item and the filter key
- AND no learniq item MUST be under `sources`

@e2e exclude Pinned by AttentionSourceServiceTest::testABrokenDeclarationIsReportedAndTheOthersStillWork and ::testEveryRuleOfTheDeclarationIsChecked.

#### Scenario: A link cannot leave the declaring app
- GIVEN an app declares `action.path: "/../settings/admin"` or `"//evil.example/x"`
- WHEN the sources are collected
- THEN the app MUST be reported under `invalid`

@e2e exclude covered by AttentionSourceServiceTest::testEveryRuleOfTheDeclarationIsChecked (phpunit), the cases 'a path that climbs out' and 'a path to another host'

### Requirement: REQ-ATT-002 The sources endpoint

`GET /api/attention/sources` MUST return `{ userId, sources: [...], invalid: [...] }` for the signed-in user. `userId` is the user's own id, which the widget writes where a filter says `@me`. It MUST require a signed-in user and MUST NOT require an administrator. It MUST NOT run any count and MUST NOT return any object data: it returns what the apps declared.

#### Scenario: A signed-in employee gets the sources
- GIVEN Pieter is signed in
- WHEN his browser asks `GET /api/attention/sources`
- THEN the answer MUST be HTTP 200 with `userId: "pieter"`, `sources` and `invalid`

@e2e exclude Pinned by AttentionControllerTest::testASignedInUserGetsTheSources. Not run in a browser.

#### Scenario: Nobody signed in
- WHEN a request without a session asks `GET /api/attention/sources`
- THEN the answer MUST be HTTP 401

@e2e exclude covered by AttentionControllerTest::testNobodySignedInGets401 (phpunit)

### Requirement: REQ-ATT-003 The count and the link come from one filter

For each source the widget MUST ask OpenRegister, as the signed-in user, for `/apps/openregister/api/objects/{register}/{schema}` with the source's filter and `_limit=1`, and MUST read `total` as the count.

Before the count is asked, the widget MUST resolve these tokens in filter values: `@me`, `@now`, `@today`, `@today+Nd`, `@today-Nd`, `@monthStart`, `@quarterStart` and `@yearStart`. A value that starts with `@` and is none of these MUST fail that source (REQ-ATT-005). It MUST NOT be sent as it is.

The link into the app MUST be the declared path with the SAME filter as its query string, tokens not resolved, so the app's list resolves them as it does for its own links. A list value MUST be written as repeated `key[]` parameters in both.

#### Scenario: The number and the list use the same filter
- GIVEN the dossiq source with the filter `assignee: "@me"`, `isFinalStatus: false`, `"deadline[lt]": "@today+1d"`
- WHEN the widget builds the count request and the link on 5 October 2026 for the user `pieter`
- THEN the count request's query MUST be `assignee=pieter&isFinalStatus=false&deadline[lt]=2026-10-06&_limit=1`
- AND the link MUST be `/apps/dossiq/cases?assignee=@me&isFinalStatus=false&deadline[lt]=@today%2B1d` (the `+` is written as `%2B`, or the app would read a space)
- AND the link's parameter names MUST equal the count's parameter names without `_limit`

@e2e exclude covered by src/services/__tests__/attentionFeed.spec.js 'the count and the link carry the same filter' (vitest), on the dossiq declaration, whose filter adds statusHiddenInLists and isDraft to this scenario's three terms

#### Scenario: An unknown token fails the source
- GIVEN a source whose filter holds `owner: "@manager"`
- WHEN the widget prepares the count
- THEN no request MUST be sent for that source
- AND the source MUST be shown as failed

@e2e exclude covered by src/services/__tests__/attentionFeed.spec.js 'an unknown token fails the source and sends nothing' (vitest)


### Requirement: REQ-ATT-004 Merging and ranking

A source needs attention when its count compared with `value` by `op` is true. The widget MUST show the sources that need attention as one list across apps, ordered by severity (`error`, `warning`, `info`), then by the higher count, then by app name, then by item id.

Each line MUST show the title, the reason with the count filled in, the app's name and a link with the action label. The widget MUST show at most `limit` lines (widget setting, 1 to 10, default 5) and MUST say how many more there are.

#### Scenario: Items from three apps in one list
- GIVEN dossiq reports 3 (error), pipelinq reports 5 (error) and decidiq reports 2 (warning)
- WHEN the widget renders
- THEN the lines MUST be pipelinq, dossiq, decidiq, in that order
- AND the dossiq line MUST read "3 of your cases are past their deadline or end today." and link to dossiq

@e2e exclude Needs three apps that ship the file. Pinned by attentionFeed.spec.js "ranks by severity, then count, then app" and AttentionWidget.spec.js "shows one line per item that needs attention".

#### Scenario: A source that does not need attention is left out
- GIVEN learniq's count is 0 and its item says `op: "gt"`, `value: 0`
- WHEN the widget renders
- THEN no learniq line MUST be shown

@e2e exclude Pinned by AttentionWidget.spec.js "leaves out a source that does not need attention".

### Requirement: REQ-ATT-005 A failure is shown as a failure

A source fails when its count request does not answer with HTTP 2xx, when the answer has no numeric `total`, when the network fails, or when a token is unknown (REQ-ATT-003). A failed source MUST be named in a line under the list ("Could not check: {apps}"). An invalid declaration (REQ-ATT-001) MUST be named there too.

The widget MUST show "Nothing needs your attention right now." only when every source was checked and none needs attention. When any source failed, it MUST NOT show that sentence.

When no app declares anything, the widget MUST say so ("None of your apps reports attention items yet."). When the sources endpoint itself fails, the widget MUST say the list could not be loaded.

One failing source MUST NOT stop the other sources from being shown.

#### Scenario: One app fails and the others are clear
- GIVEN dossiq's count answers HTTP 500 and pipelinq's count is 0
- WHEN the widget renders
- THEN it MUST show "Could not check: dossiq"
- AND it MUST NOT show "Nothing needs your attention right now."

@e2e exclude Staging a failing OpenRegister answer needs request interception against an app that ships the file. Pinned by AttentionWidget.spec.js "a failed source is named and never reads as nothing to do".

#### Scenario: One app fails and another needs attention
- GIVEN dossiq's count fails and pipelinq's count is 5
- WHEN the widget renders
- THEN the pipelinq line MUST be shown
- AND "Could not check: dossiq" MUST be shown under it

@e2e exclude Pinned by AttentionWidget.spec.js "a failed source does not hide the others".

#### Scenario: Everything checked, nothing to do
- GIVEN two sources, both checked, both with count 0
- WHEN the widget renders
- THEN it MUST show "Nothing needs your attention right now."

@e2e exclude Pinned by AttentionWidget.spec.js "says nothing needs attention only when every source was checked".

#### Scenario: No app declares anything
- GIVEN the sources endpoint answers with no sources and no invalid declarations
- WHEN the widget renders
- THEN it MUST show "None of your apps reports attention items yet."

@e2e exclude Pinned by AttentionWidget.spec.js "says so when no app declares anything". This is also what the widget shows on an instance today, until an app ships the file; that was not looked at in a browser.

### Requirement: REQ-ATT-006 The widget type

LaunchPad MUST offer the widget as type `attention`, named "First today", in the add-widget picker. Its only setting is `limit`. It MUST be on LaunchPad's widget type list (`lib/widget-types.json`), so templates, showcases and imports can place it. The line colour MUST come from Nextcloud's theme variables, and severity MUST also be said in text for assistive technology, not by colour alone.

#### Scenario: The widget can be added
@e2e exclude covered by src/constants/__tests__/widgetRegistry.completeness.spec.js::listWidgetTypes() MUST surface every EXPECTED_TYPES entry with non-null form + renderer (vitest)
- GIVEN an employee edits a dashboard
- WHEN they open the add-widget picker
- THEN "First today" MUST be offered

### Requirement: Vandaag eerst can draw one card per record (REQ-ATT-007)

An attention widget with `content.itemCards: true` SHALL ask every source for up to `content.limit` records instead of
one count, and SHALL draw one card per record: the record's own name as the title, the source's title as the reason
("De beslistermijn loopt vandaag af"), the app that owns it, and one action that opens the record, named by the
source ("Zaak openen", "Beantwoorden", "Paraferen") or "Open {item}" when the source names none. The cards SHALL keep
the merge and ranking order of REQ-ATT-004 and SHALL stop at `content.limit` in total. Without `itemCards` the widget
SHALL draw one item per source with its count, as before.

#### Scenario: Two cases due today

- **GIVEN** dossiq reports two cases whose decision term ends today, and the widget sets `itemCards: true` and `limit: 3`
- **WHEN** Pieter opens the start page
- **THEN** Vandaag eerst shows two cards, each named by its case, each with "De beslistermijn loopt vandaag af" and "Zaak openen"
- **AND** "Zaak openen" opens that case in dossiq

#### Scenario: Without item cards

- **GIVEN** the same feed and a widget without `itemCards`
- **WHEN** the widget renders
- **THEN** it shows one item for the dossiq source with the count 2

### Requirement: REQ-ATT-WIDGET-ONLY-001 An attention widget can list only its own sources
An attention widget with `content.appSources: false` SHALL count only the sources in `content.sources`; the apps'
declared sources and invalid declarations SHALL be left out, not reported as failed. Without the option both count.

#### Scenario: own sources only
- GIVEN a placement with `appSources: false` and one source of its own
- WHEN Dossiq declares "Cases past their deadline"
- THEN the widget shows only its own source's rows and names no failed app

### Requirement: REQ-ATT-RECORD-TITLE-001 A source can name each record's row
A source with `recordTitle` SHALL name each record's row with that template filled from the record (`{path}` tokens as
in `recordReason`); a record that fills no token SHALL keep its `title`, `name` or id.

#### Scenario: an appointment named by place and subject
- GIVEN `recordTitle: "Afspraak {location}: {subject}"`
- WHEN the record has location "Balie 2" and subject "Inschrijving eenmanszaak"
- THEN the row reads "Afspraak Balie 2: Inschrijving eenmanszaak"

### Requirement: REQ-ATT-WHEN-SOURCE-001 A source can name the date of its "when" column
A source with `whenField` SHALL have its rows' "when" column read that field instead of the widget's
`content.whenField`. With `whenPrecision: "day"` a date today SHALL read "today" even when it has a time.

#### Scenario: a callback due today at 17:00
- GIVEN a source with `whenField: "slaDeadline"` and `whenPrecision: "day"`
- WHEN a record's slaDeadline is today 17:00
- THEN its "when" column reads "today"

### Requirement: REQ-ATT-ORDER-WHEN-001 An attention list can be in time order
With `content.order: "when"` the rows SHALL be ordered by their "when" date, earliest first, and rows without one SHALL
follow in their ranked order. Without it the ranked order stays.

#### Scenario: appointment before a termijn
- GIVEN rows dated today 11:00 and 3 December, and one undated row
- THEN they read 11:00, 3 December, then the undated row

### Requirement: REQ-ATT-RECORD-PATH-001 A source can link each record elsewhere in its app
A source with `recordPath` SHALL link each record's row to that path inside the app, `{field}` tokens filled from the
record and URL-encoded, when every token has a value; otherwise to `<action path>/<id>`. A path outside the app or with
`..` SHALL be dropped.

#### Scenario: appointment links to its client
- GIVEN `recordPath: "/clients/{customerId}"` on a Pipelinq source
- WHEN the appointment's customerId is `c1`
- THEN the row links to `/apps/pipelinq/clients/c1`

### Requirement: The attention widget can draw ruled rows with a when column
The attention widget MUST, with `content.layout` set to `list`, draw each item as one link row holding a when
column, the title over the reason, and a chevron, and MUST NOT draw the app chip, the action button or the row filter.
With `content.whenField` set and a per-record item, the when column MUST show that record field's date: the time when
it falls today and has one, "today" when it falls today without one, otherwise day and month. Otherwise the column
MUST stay empty. Without `layout: "list"` the widget MUST draw as before.

#### Scenario: a case due today at eleven
- GIVEN an attention widget with `layout: "list"`, `itemCards: true`, `whenField: "deadline"`
- AND a listed case whose deadline is today 11:00
- WHEN the widget renders
- THEN its row starts with "11:00" and the whole row links to the case

#### Scenario: a widget without the option
- GIVEN an attention widget without `layout`
- WHEN it renders
- THEN each item shows its app chip and action button as before

### Requirement: REQ-ATT-ROW-ALIGN-001 An attention list can centre its rows
An attention widget with `content.layout: "list"` and `content.rowAlign: "center"` SHALL centre each row's "when" column
and chevron vertically on the row. Without it the rows SHALL stay top-aligned.

#### Scenario: centred rows
- GIVEN an attention placement with `layout: "list"` and `rowAlign: "center"`
- WHEN a row has a two-line title and reason
- THEN its time sits in the middle of the row, left of the title

#### Scenario: option left out
- GIVEN an attention placement without `rowAlign`
- THEN the widget has no `attention-widget--rows-centred` class and renders as before

### Requirement: REQ-ATT-RECORD-REASON-001 A source can write each record's line
An attention source with `recordReason` SHALL, when the widget draws one item per record, use that template filled from
the record as the item's reason: `{path}` reads a field, `{path|longdate}` writes a date with the month in words. A
record that fills none of its tokens SHALL keep the source's title as its reason.

#### Scenario: line from the record
- GIVEN a source with `recordReason: "{identifier} · termijn {deadline|longdate}"`
- WHEN it lists the case `HR-2026-0380` with deadline 3 December
- THEN that row's reason reads "HR-2026-0380 · termijn 3 december"

#### Scenario: nothing to fill
- GIVEN the same source and a record without identifier and deadline
- THEN that row's reason is the source's title

### Requirement: The attention widget can carry its own sources
The attention widget MUST, with `content.sources` set, count each listed source after the apps' declared sources, as
the signed-in user, by the rules of an `appinfo/attention.json` item, with `appId` naming the app that owns the
records and the link. It MUST name a source that breaks a rule as failed and keep the others. It MUST prefix the
source's `action.path` with `/apps/<appId>`. Without `content.sources` the widget MUST read the apps' declarations only.

#### Scenario: a case due in three days
- GIVEN an attention widget whose `content.sources` lists Dossiq cases with assignee `@me` and a deadline from tomorrow
  up to a week
- AND the reader has one case due in three days and none past their deadline
- WHEN the widget renders with `itemCards: true`
- THEN it shows that case as a row linking to `/apps/dossiq/cases/<id>`

#### Scenario: an invalid widget source
- GIVEN a widget source with severity "loud"
- WHEN the widget loads
- THEN that source's app is named as failed and the other sources still show

#### Scenario: a widget without the option (attention widget can carry its own sources)
- GIVEN an attention widget without `content.sources`
- WHEN it loads
- THEN it counts the apps' declared sources only, as before

@e2e exclude covered by src/services/__tests__/attentionFeed.spec.js "counts the apps' declared sources only when the widget names none" (vitest)

### Requirement: REQ-ATT-CALENDAR-001 A widget source can list the reader's calendar events

An attention widget's own source with `kind: "calendar"` SHALL count the
reader's events from the calendars its placement names (`internalCalendars`,
`externalIcsUrls`), inside the source's window (`from`, `to`; default `@now`
to `@today+1d`), keeping only events whose title contains `titleContains`
when set. Each event SHALL be a record whose row reads its fields through
`recordTitle` / `recordReason`, whose "when" column reads its start, and whose
link opens the Calendar app. A failed read SHALL fail the source, never count
as zero.

#### Scenario: A work instruction session in Vandaag eerst

- **GIVEN** a "Vandaag eerst" placement with `internalCalendars: ["personal"]` and a calendar source with `titleContains: "Werkinstructie"`, `recordTitle: "{title} lezen"`, `recordReason: "{description}"`
- **AND** the reader has the events "Weekstart team registratie" at 09:30 and "Werkinstructie UBO-opgave 2.3" at 15:30 today
- **WHEN** the list loads at 08:30
- **THEN** it shows one calendar row "Werkinstructie UBO-opgave 2.3 lezen" with "15:30" in its when column, linking to the Calendar app

@e2e exclude covered by src/services/__tests__/attentionFeed.spec.js 'lists the events still to come whose title matches, read through the placement' (vitest)

#### Scenario: The calendar cannot be read

- **GIVEN** a calendar source
- **WHEN** the events endpoint fails
- **THEN** the source is failed and named, not shown as nothing to do

@e2e exclude covered by src/services/__tests__/attentionFeed.spec.js 'fails the source, never a zero, when the calendar cannot be read or the placement is unknown' (vitest)

### Requirement: The attention widget can draw ruled rows with the app and the action at the end
The attention widget MUST, with `content.layout` set to `rows`, draw each item as one row holding a severity mark as
tall as the row's text, the title over the reason, the app chip and the action, in that order, with a rule between
rows and no row filter. Without `layout: "rows"` the widget MUST draw as before.

#### Scenario: Today first on the start page
- GIVEN an attention widget with `layout: "rows"` and two items
- WHEN the widget renders
- THEN each row shows the mark, the title and reason, the app chip and the action button on one line
- AND no filter field is drawn

#### Scenario: a widget without the option (attention widget can draw ruled rows with the app)
- GIVEN an attention widget with `layout: "columns"`
- WHEN it renders
- THEN no severity mark span is drawn and the columns layout is unchanged

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/AttentionWidget.spec.js 'draws no mark without the option' and 'takes 1 to 4 columns and falls back to 3' (vitest)
