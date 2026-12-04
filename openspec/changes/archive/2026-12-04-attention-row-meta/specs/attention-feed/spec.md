## ADDED Requirements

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
