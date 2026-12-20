## ADDED Requirements

### Requirement: REQ-TFW-009 The card picks what needs the reader first
With `content.order` set to `first`, the card SHALL list overdue records of a source with a `dueField` first (marked
urgent), then records due today, then the other sources' records in their declared order. A record without a due date
SHALL only fill rows that are left, oldest first; a record due on a later day SHALL NOT be listed.

#### Scenario: Tasks before tickets before the agenda
- GIVEN sources for open tasks (`dueField: dueDate`), tickets waiting on the reader and today's meetings, in that order
- WHEN the reader has a task due yesterday, a task due today, a task due next week, a waiting ticket and a meeting
- THEN the card lists the overdue task (urgent), the task due today and the ticket
- AND the task due next week is not listed

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/TodayFirstWidget.spec.js 'picks overdue and due-today tasks first, then the declared sources, under order "first"' (vitest)

#### Scenario: Undated tasks fill what is left
- GIVEN the same sources and a limit of three
- WHEN the reader has only a meeting today and two open tasks without a due date
- THEN the card lists the meeting, then the older task, then the newer one

@e2e exclude Needs CalDAV tasks with due dates on the instance; pinned by attentionFeed.first.spec.js and TodayFirstWidget.spec.js.
