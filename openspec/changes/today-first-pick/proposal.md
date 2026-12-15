# "Vandaag eerst" picks what needs you first

## Why
On cloud.conduction.nl the today-first hero said "Nothing needs you first today" while Ruben had 54 open tasks, and in
the local demo it showed one row while Noor had an overdue task and two due today (launchpad cloud feedback, items 3
and e, 14 Dec 2026). The `conduction` template declared only tickets and today's meetings as sources, and `order:
"when"` sorts everything by one date, so a task could never come first.

## What changes
- **`content.order: "first"`** on the `today-first` widget: overdue records first (marked urgent), then records due
  today, then the other sources in the order the widget declares them (tickets waiting on you, today's agenda),
  earliest first within each; a record without a due date only fills what is left, oldest first; a record due on a
  later day is left out. At most `limit` rows; empty only when nothing qualifies.
- **Widget source fields**: `dueField` (the record's due date for the pick) and `perSource` (1 to 100 records read),
  because the CalDAV task source filters by status only, not by date. `recordPath: "/"` links a row to the app's start
  page (Tasks has no page per task id).
- **Template `conduction` and seed `conduction-boards`**: a `tasks-due` source (open tasks, `dueField: dueDate`) first,
  `order: "first"`; templateVersion 9, seedVersion 8.

## Out of scope
The hero's language (item 4), the KPI row (item 6), the hero inset and title row (items 1, a, d) and the mesh motion
(item 2) are separate parts of the same lane.
