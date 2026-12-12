# The Conduction dashboard: a today-first hero, a `conduction` template and seed, a `commonground-werkplek` template

## Why
cloud.conduction.nl, Conduction's own Nextcloud, should open on the newly drawn Conduction dashboard: board
`conduction/LpToday` in ConductionNL/design-system (`screens-src/conduction/LpToday.dc.html`, rendered at
https://identity.conduction.nl/screens/boards/conduction-LpToday.html?ds=conduction). LaunchPad has no template or seed
for it, and nothing references LpToday's Conduction set.

Ruben (12 Dec 2026) added one thing to the board: the page opens with a hero like the "Vandaag eerst" panel of the
Common Ground DAWO workspace (`commonground/LpWorkspace`): the date, a greeting with the reader's first name, one sentence
built from counts, a primary and a secondary action, and a card with up to three prioritised items. A Fable lane draws
the Conduction version (part `TodayFirst`, branch `design/conduction-today-first-hero` in design-system). It must be one
generic widget, configured per dashboard, its data from existing providers and its look from the theme tokens, so
conduction, commonground and the demos share it.

A dashboard in LaunchPad is configuration: the board is reproduced widget by widget with existing renderers. What has no
data source is listed as a gap below, not faked.

## What changes
- **New widget type `today-first`** (REQ-TFW-001..005): renderer, settings form, registry entry, the widget-types and
  widget-text-paths lists, picker line and sample. It composes what exists: the greeting and date of the title widget,
  its summary counts (REQ-TTL-010) and the attention sources (`content.sources`, a register or the calendar). It names
  no app.
- **Summary counts can read a Nextcloud dashboard widget** (`{type: "nc-widget", widgetId, limit}`), the count source
  app tiles already use. Unread mail is `mail-unread` (Nextcloud Mail, items API v2). `limit` (up to 30) lifts the
  API's default page of 7, so a count can pass 7. The title widget reads the same counts.
- **Shipped template `conduction`** (REQ-TMPL-024): board conduction/LpToday with the hero on top.
- **Shipped template `commonground-werkplek`** (REQ-TMPL-025): board commonground/LpWorkspace, the DAWO workspace.
- **Demo seed `conduction-boards`**: the Conduction team of the board (Noor, Jules, Sam, Fenna) in group
  `conduction-dienstverlening`, the release note as an announcement, and the `conduction` page as their start, in Dutch
  with English beside it.

## Board to configuration, conduction/LpToday

| Board block | Widget | Configuration | Status |
|---|---|---|---|
| Hero (Ruben's addition, part TodayFirst) | `today-first` | date + week, greeting, "Je hebt {tasks} en {tickets}." (tasks/nc-task open, pipelinq ticket new/in_progress on `@me`), Naar mijn zaken / Agenda, "Vandaag eerst": tickets waiting on the reader, meetings today | built |
| Title row ("Goedemorgen, Noor", Widgets, Naar mijn zaken) | `title` + hero | the page h1 stays the title widget (REQ-TTL-002), one row, the page's controls; the greeting and the actions moved into the hero | partial, see decision 1 |
| KPI Mijn zaken "5 open" | `stat` | pipelinq `ticket`, `assignee` `@me`, in_progress, linked to the pipelinq tickets | built; the status chip ("Op schema") has no renderer |
| KPI Klanttickets "7" | `stat` | pipelinq `ticket`, `assignee` `@me`, new / in_progress / awaiting_customer | built; no status chip |
| KPI Upgrades gepland "12 van 31" | none | | gap 1 |
| KPI Uptime klanten "99,97%" | none | | gap 2 |
| Mijn taken | `object-list` | virtual register `tasks`, schema `nc-task` (the reader's CalDAV tasks), open, by `dueDate` | built; the tick box to close a task is not drawn (read-only projection) |
| Vandaag | `calendar` | `personal`, agenda, today | built |
| Klanttickets | `object-list` | pipelinq `ticket` on `@me`, open statuses, `{reference} · {client.name}`, status as a badge | built; "Reactietijd deze week" is gap 3 |
| Mijn klanten | `object-list` | pipelinq `client`, `accountOwner` `@me`, `{segment}` | partial: the apps, users and open counts per customer are gap 4 |
| Installaties deze week | none | | gap 5 |
| Team Dienstverlening | `people` | group `conduction-dienstverlening`, role and Nextcloud user status | built |
| Van Conduction (release note) | `announcements` | one card, newest first | built |

## Gaps, each with the smallest generic proposal
1. **Upgrades gepland (12 van 31).** No register holds customer environments or planned upgrades. Proposal: environments
   as pipelinq `contract` or a stackiq installation schema with a `plannedUpgrade` date; the KPI is then a `gauge`
   (count with the date set, against the count of environments). No new widget.
2. **Uptime klanten (99,97%).** No monitoring data in OpenRegister. Proposal: an integriq source that writes one
   measurement per environment per day into a generic measurement schema; the KPI is a `stat` with `metric: avg`.
3. **Reactietijd deze week.** Proposal: a calculated field on pipelinq `ticket` (first answer minus `occurredAt`), the
   footer line a `stat` with `metric: avg` over this week.
4. **Apps, users and open tickets per customer.** Proposal: calculated fields on pipelinq `client` (open tickets as a
   relation count; apps and users from the environment record of gap 1), then the list shows them as columns.
5. **Installaties deze week (app store, 312, per day).** Nothing in Nextcloud holds app store installs. Proposal: an
   integriq source that copies apps.nextcloud.com download counts per day into the same measurement schema as gap 2;
   the card is the existing `chart` (bar, time series bucketed by day).
6. **KPI status chips** ("Op schema", "Binnen SLA"). `stat` has no status line. Proposal: a `statusWhen` rule list on
   `stat` (the `rowMark` / `variantWhen` shape object-list already has).
7. **Unread mail in a sentence** counts at most 30 items (the items API's cap).

## Board to configuration, commonground/LpWorkspace (DAWO)

| Board block | Widget | Configuration | Status |
|---|---|---|---|
| Hero with "Vandaag eerst" | `today-first` | "Je hebt {cases} en {mail}." (dossiq cases with a deadline this week, `mail-unread`), Naar mijn zaken / Mijn agenda, first: cases with a deadline today, meetings today | built; "3 afspraken" is not counted (no today-only event count) |
| Agenda | `calendar` | `personal`, today | built |
| Mijn zaken met een termijn | `object-list` | dossiq `case` on `@me` with a deadline, by deadline | built |
| Postvak | `nc-widget` | `mail-unread` | built |
| Recente bestanden | `recent-work` | files | built (needs the Activity app) |
| Je apps | `container` | the app list, most used | built; counters per app as on the board are not drawn |
| Mededelingen | `announcements` | newest first | built |
| Team Burgerzaken | `people` | no group filter in the template; the installer sets it | built |

## Conduction staff's cases are pipelinq tickets
Ruben (12 Dec 2026): at Conduction "mijn zaken" are the customer tickets in pipelinq, not dossiq cases. So the hero's
"Naar mijn zaken" opens `/apps/pipelinq/tickets`, the "Mijn zaken" figure counts the reader's tickets in progress and
links there, and the `conduction` template reads no dossiq at all (template version 2, seed version 2). The Common
Ground workspace keeps dossiq: there the cases are a municipality's.

## Not in this change
- The data for the demo seed's pipelinq widgets. A pipelinq example data set for Conduction is being built in parallel
  in ConductionNL/pipelinq; once it is merged the seed can run on its accounts and rows. Until then the ticket and
  customer lists stay empty or hidden (`hideWhenUnavailable`). The seed creates no tasks or events.
- Installing on cloud.conduction.nl (Ruben, `occ launchpad:template:install conduction`).
- The pixel match against the Fable lane's TodayFirst board: the hero takes its colours from theme tokens and exposes
  `--today-first-*` custom properties for the theme to tune.
