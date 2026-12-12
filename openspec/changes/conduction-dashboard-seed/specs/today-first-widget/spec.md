## ADDED Requirements

### Requirement: REQ-TFW-001 The hero greets the reader by first name
The `today-first` widget SHALL show, on the theme's primary ground, the date (with the ISO week when
`dateLineWeek` is true, without a date when `showDate` is false) and under it a greeting with the reader's first name
that follows the time of day, written by the same helper as the title widget's greeting heading. The page's h1 stays
the title widget (REQ-TTL-002): the greeting is an h2 and the card's title an h3.

#### Scenario: Noor opens her start page in the morning
- GIVEN a dashboard with a `today-first` widget and `showDate` true
- WHEN Noor de Vries opens it at 08:30 on 12 December
- THEN the widget shows the date of 12 December
- AND the greeting reads "Goedemorgen, Noor" in Dutch and "Good morning, Noor" in English

@e2e exclude Pinned by TodayFirstWidget.spec.js; the greeting depends on the clock, which the e2e instance does not fix.

### Requirement: REQ-TFW-002 One sentence of live counts
The widget SHALL say one sentence under the greeting, `content.summary`, in the shape of the title widget's summary
(REQ-TTL-010): a text whose `{name}` placeholders become counts, each in its `one` or `other` form. A count SHALL read a
register (`register`, `schema`, `filter`, `@me` and `@today` tokens resolved) or a Nextcloud dashboard widget's items
(`type: "nc-widget"`, `widgetId`, optional `limit` of at most 30 items). The sentence SHALL be left out when any count
does not answer, so it never shows a wrong number. The title widget SHALL read the same two kinds of count.

#### Scenario: Tasks from a register and unread mail from Nextcloud Mail
- GIVEN a summary "Je hebt {tasks} en {mail}." with a count on `tasks/nc-task` and a count on `mail-unread` with `limit` 30
- WHEN the reader has 1 open task and 12 unread mails
- THEN the sentence reads "Je hebt 1 open taak en 12 ongelezen mails."
- AND the mail count asks the dashboard items API for 30 items

#### Scenario: A count does not answer
- GIVEN the same summary and an instance without Nextcloud Mail
- WHEN the reader opens the page
- THEN no sentence is shown

@e2e exclude Needs Mail and live registers on the instance; pinned by TodayFirstWidget.spec.js, titleSummary.spec.js and tileCount.spec.js.

### Requirement: REQ-TFW-003 The hero carries at most two actions
`content.actions` SHALL hold at most one `primary` and one `secondary` action, each a label and a path on this
Nextcloud (starting with one `/`, never `//` or another host). The primary SHALL be drawn first. An action without a
label or with another address SHALL be left out.

#### Scenario: Two actions, one of them from elsewhere
- GIVEN actions "Naar mijn zaken" (`/apps/pipelinq/tickets`, primary), "Agenda" (`/apps/calendar/`) and one to `https://example.org/`
- WHEN the widget is drawn
- THEN it shows "Naar mijn zaken" then "Agenda"
- AND no link leaves this Nextcloud

@e2e exclude Pinned by TodayFirstWidget.spec.js (heroActions).

### Requirement: REQ-TFW-004 The card lists the first things of today
The widget's card SHALL list at most `limit` rows (1 to 5, 3 by default) from the attention sources the widget declares
(`content.sources`: register sources and `kind: "calendar"` sources, the rules of the attention feed), one row per
record, earliest first when `order` is `when`. The apps' own declarations SHALL count only when `appSources` is true.
Each row SHALL be a link with a number, a mark in the colour of its severity (`error`, `warning`, `info`; read out for
assistive technology), its title and, at the right, the time when it falls today with a time, else its per-record line
(a reference). With nothing to list the card SHALL say so; when the list cannot be read it SHALL say that instead.

#### Scenario: A meeting and a case
- GIVEN sources for cases with a deadline today (`error`, `recordReason` "{identifier}") and for meetings today
- WHEN the reader has case Z-2026-0412 due today and a meeting at 09:30
- THEN the card lists the meeting with "09:30" and the case with "Z-2026-0412"
- AND the case's mark is drawn in the error colour and read as "Urgent:"

@e2e exclude Needs dossiq cases and calendar events on the instance; pinned by TodayFirstWidget.spec.js.

### Requirement: REQ-TFW-005 The widget is configuration
The widget SHALL name no app and no organisation in its code: its counts, actions and sources come with the dashboard
(a template, a seed or an import). Its colours SHALL be theme tokens, with `--today-first-ground`, `--today-first-card`,
`--today-first-row`, `--today-first-action` and their text colours as custom properties a theme can set. Its settings
form SHALL edit the card's title and its number of lines and SHALL keep every other part of the content as it was. Its
reader texts (summary text and forms, action labels, the card's title, the sources' texts) SHALL be translatable
(REQ-WTL-008).

#### Scenario: An editor shortens the card
- GIVEN a `today-first` widget with counts, actions and sources
- WHEN an editor sets "Lines to show" to 2 and saves
- THEN the card lists at most two rows
- AND the counts, actions and sources are unchanged

@e2e exclude Pinned by TodayFirstWidgetForm.spec.js; the add-widget modal's merge is nc-vue's.
