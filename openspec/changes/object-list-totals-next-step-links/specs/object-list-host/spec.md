## ADDED Requirements

### Requirement: An object list can close with the sum of a field (REQ-WDG-075)
An `object-list` placement with `content.footerSum` SHALL draw one line under its rows: `footerSum.text`, a reader
text, with `{sum}` the sum of `footerSum.field` over every record the list's register, schema and filter match, at
most `footerSum.limit` (default 200), not only the rows shown. Records the reader may not read are not counted. The
line SHALL NOT show while the totals are not read or the read failed.

#### Scenario: The open value of all leads
- GIVEN four open leads of Noor worth 24.000, 18.500, 9.800 and 6.400 euro
- AND a list with `limit` 2 and `footerSum` `{text: "Open: {sum}", field: "value", format: {style: "currency", currency: "EUR", decimals: 0}}`
- WHEN Noor opens the page in Dutch
- THEN the list shows two leads and closes with "Open: € 58.700"

### Requirement: The footer sum can be weighted through a relation (REQ-WDG-079)
`footerSum.weight` SHALL give `{weighted}`: the sum of `footerSum.field` times a weight per record. `weight.field` is
the number and `weight.scale` (default 1) divides it. It is read on the record, or on the extended relation
`weight.relation`, or on the item of the list `weight.list` on that relation whose fields equal the row fields named in
`weight.match`. A record without a weight counts zero. `footerSum.roundTo` rounds the weighted sum.

#### Scenario: The weighted lead value
- GIVEN the four leads in stages with probability 50, 30, 10 and 90 in their pipeline's `stages`
- AND `weight` `{relation: "pipeline", list: "stages", match: {name: "stage"}, field: "probability", scale: 100}` and `roundTo` 100
- WHEN the list closes with "Open: {sum} · gewogen {weighted}"
- THEN it reads "Open: € 58.700 · gewogen € 24.300"

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/ObjectListHost.spec.js 'closes the list with the sum of every matching record, weighted by stage' (vitest)

### Requirement: The footer figures follow the reader's locale (REQ-WDG-080)
Both footer figures SHALL be formatted in the reader's locale with `footerSum.format`: `style` `currency` with
`currency`, or a plain number, with `decimals` fraction digits. Plain footer links (an `href`, no `route` or `group`)
SHALL sit on the same line, at its end.

#### Scenario: The same line in English
- GIVEN the same list, its text in English "Open: {sum} · weighted {weighted}", and an English reader
- WHEN the page opens
- THEN the line reads "Open: €58,700 · weighted €24,300" with "All leads" at its end

### Requirement: An object list column can show a row's next step (REQ-WDG-076)
A column with `type` `next-step` SHALL show, per row, the earliest open record of `nextStep.register` /
`nextStep.schema` whose `nextStep.relation` field holds the row's id: its `nextStep.title` field, a middle dot and its
`nextStep.date` field as a short date in the reader's locale. Open means every field of `nextStep.open` holds one of its
values. The list SHALL read the next steps of the rows it shows in one request per batch of rows.

#### Scenario: The next step of a lead
- GIVEN lead "Uitbreiding met Decidiq" with open task "Offerte Decidiq versturen" due Tuesday 15 December 2026 and a completed task due earlier
- WHEN the list shows the lead with a `next-step` column on `crmTask` by `leadId`
- THEN its cell reads "Offerte Decidiq versturen · di 15 dec"

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/ObjectListHost.spec.js "reads the rows' next steps in one request and draws them" (vitest)

### Requirement: A next step without a date (REQ-WDG-081)
Records with a date SHALL come before records without one. A record without a date SHALL show its
`nextStep.dateFallback` field instead, or its title alone. A row without an open record shows `nextStep.emptyLabel`, a
reader text, or nothing.

#### Scenario: A task without a deadline
- GIVEN lead "Filinq naast OpenCatalogi" whose only open task "Hoeksche Waard terugbellen over Filinq" has no deadline and `preferredTimeSlot` "Deze week"
- WHEN the column names `dateFallback: "preferredTimeSlot"`
- THEN its cell reads "Hoeksche Waard terugbellen over Filinq · Deze week"

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/ObjectListHost.spec.js "reads the rows' next steps in one request and draws them" (vitest)

### Requirement: An object list row can open a route of another app (REQ-WDG-077)
An `object-list` placement with `content.rowLink` `{app, path}` SHALL open `/apps/<app><path>` through the instance's
URL generator when a row is clicked, each `{field}` in `path` filled from the row (`{id}` is the record id) and
URL-encoded. A ctrl, cmd or shift click or a middle click opens a new tab. A path with a token left unfilled opens
nothing. `rowLink` does nothing when the placement also sets `rowRoute`.

#### Scenario: A lead opens in pipelinq
- GIVEN "Mijn leads" with `rowLink` `{app: "pipelinq", path: "/leads/{id}"}`
- WHEN Noor clicks the row "Uitbreiding met Decidiq"
- THEN pipelinq opens that lead at `/apps/pipelinq/leads/<id of the lead>`

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/ObjectListHost.spec.js 'opens the row in the other app, in a new tab on a modifier click' (vitest)

### Requirement: A widget's header link can carry query parameters (REQ-WDG-078)
A placement's `content.headerLink` MAY name `query`, an object of parameters. The card SHALL draw the link with the
parameters URL-encoded and appended to `href`, after `&` when `href` already has a query. Empty values are left out.

#### Scenario: The link to one pipeline
- GIVEN `headerLink` `{label: "Pijplijn Uitbreidingen", href: "/index.php/apps/pipelinq/pipeline", query: {pipeline: "uitbreidingen-bij-klanten"}}`
- WHEN the card draws
- THEN the link opens `/index.php/apps/pipelinq/pipeline?pipeline=uitbreidingen-bij-klanten`

@e2e exclude covered by src/components/__tests__/WidgetWrapper.spec.js "appends the link's query parameters to its href" (vitest)
