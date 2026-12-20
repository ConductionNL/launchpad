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
The widget SHALL say one sentence under the greeting, `content.summary`, shaped like the title widget's summary
(REQ-TTL-010): `{name}` placeholders become counts in their `one` or `other` form. A count SHALL read a register
(`@me` and `@today` resolved) or a Nextcloud dashboard widget's items (`type: "nc-widget"`, `widgetId`, `limit` up to
30). The sentence SHALL be left out when a count does not answer. The title widget SHALL read the same counts.

#### Scenario: Tasks from a register and unread mail from Nextcloud Mail
- GIVEN a summary "Je hebt {tasks} en {mail}." with a count on `tasks/nc-task` and a count on `mail-unread` with `limit` 30
- WHEN the reader has 1 open task and 12 unread mails
- THEN the sentence reads "Je hebt 1 open taak en 12 ongelezen mails."
- AND the mail count asks the dashboard items API for 30 items

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/TodayFirstWidget.spec.js 'says one sentence of live counts, read from a register and from a dashboard widget' (vitest; the same sentence in English)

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
The card SHALL list at most `limit` rows (1 to 5, default 3) from `content.sources` (register and calendar sources;
the apps' own only with `appSources`), one per record, earliest first when `order` is `when`. Each row SHALL be a link
with a number, a severity mark read out for assistive technology, its title and at the right its time today or its
per-record line. An empty list and a failed read SHALL each say so.

#### Scenario: A meeting and a case
- GIVEN sources for cases with a deadline today (`error`, `recordReason` "{identifier}") and for meetings today
- WHEN the reader has case Z-2026-0412 due today and a meeting at 09:30
- THEN the card lists the meeting with "09:30" and the case with "Z-2026-0412"
- AND the case's mark is drawn in the error colour and read as "Urgent:"

@e2e exclude Needs dossiq cases and calendar events on the instance; pinned by TodayFirstWidget.spec.js.

### Requirement: REQ-TFW-005 The widget is configuration
The widget SHALL name no app and no organisation in its code: counts, actions and sources come with the dashboard.
Its colours SHALL be theme tokens, with `--today-first-*` custom properties a theme can set. Its settings form SHALL
edit the card's title and number of lines and keep the rest of the content. Its reader texts SHALL be translatable
(REQ-WTL-008).

#### Scenario: An editor shortens the card
- GIVEN a `today-first` widget with counts, actions and sources
- WHEN an editor sets "Lines to show" to 2 and saves
- THEN the card lists at most two rows
- AND the counts, actions and sources are unchanged

@e2e exclude Pinned by TodayFirstWidgetForm.spec.js; the add-widget modal's merge is nc-vue's.

### Requirement: REQ-TFW-006 The hero moves a little, and never under reduced motion
With `content.mesh` the hero SHALL draw a decorative hex mesh (`aria-hidden`) in its corner: three solid hexes drift
out of step (opacity and a small rise), the outlines sway a few px at half that tempo. The card's rows SHALL enter once,
staggered; on hover only a row's number SHALL lift. Tempos SHALL be `--lp-motion-*` properties. Under
`prefers-reduced-motion: reduce` nothing SHALL move.

#### Scenario: A reader who asked for less motion
- GIVEN the `conduction` template, whose hero has `mesh: true`
- WHEN a reader whose system asks for reduced motion opens the dashboard
- THEN the mesh and the rows are drawn at rest, at full opacity
- AND hovering a row moves nothing

@e2e exclude Motion is CSS; pinned by TodayFirstWidget.spec.js and checked in a browser with reduced motion emulated.

### Requirement: REQ-TFW-007 The hero keeps its own text colour and can draw a light card
Every text in the hero SHALL take its colour from the `--today-first-*` properties, never from a theme's heading or
link rule. With `content.card` set to `light` the card SHALL be drawn on the main background in the main text colour,
each row's number in a pointy-top hex in its severity colour. Without it the card keeps today's look.

#### Scenario: A theme colours every heading
- GIVEN a theme whose rule colours `h2`, `p` and `a` in page ink with an id selector
- WHEN the reader opens a dashboard with a `today-first` hero
- THEN the greeting, the date line, the summary and the secondary action are drawn in `--today-first-text`

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/TodayFirstWidget.spec.js 'keeps the hero text in its own colour, whatever a theme says of headings and links' and 'keeps the secondary action a ghost button with its label, whatever a theme fills buttons with' (vitest, stylesheet grounding)

#### Scenario: The conduction template's light card
- GIVEN the `conduction` template, whose hero has `card: "light"`
- WHEN the card lists an urgent case and a meeting
- THEN the card is white with dark text and no frame, its rows parted by a hairline
- AND the case's number sits in a 28 by 32 px pointy-top hex in the error colour, the meeting's in the primary colour
- AND the per-record line is set in a monospace face

@e2e exclude Colours are CSS; pinned by TodayFirstWidget.spec.js and checked against the conduction/TodayFirst board.

### Requirement: REQ-TFW-008 The hero is the dashboard's first block, chrome-less, with its own accent
The `today-first` widget SHALL render without the widget card round it (no frame, no wrapper header), so the hero's own
ground and radius are the outer edge. With `content.accent` set to a `#rrggbb` colour the primary action SHALL be drawn
in that colour with a white label; any other value SHALL be ignored. No action SHALL be underlined by a theme's link rule.

#### Scenario: The conduction hero
- GIVEN the `conduction` template, whose hero has `accent: "#c64e0b"`
- WHEN the reader opens the dashboard
- THEN the hero is not wrapped in a white widget card
- AND "Naar mijn zaken" is a solid orange button with a white, not underlined, label, and "Mijn agenda" the outlined one

@e2e exclude Chrome and colours are CSS and wrapper props; pinned by TodayFirstWidget.spec.js and WidgetWrapper specs, checked against the conduction/TodayFirst board.
