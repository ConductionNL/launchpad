# kvk-kcc-agenda-marked Specification

## Purpose
compdiff kvk/Dashboard (local measure 20261202-0756): card "Agenda" content.firstRowInsetLeft 23 on the board, 81 live.
The board draws each event as the work list beside it: a bar at the row's start, the start time opening the bold title,
the place below. The `start` layout puts the time in its own 48px column.

## Requirements

### Requirement: The kvk KCC Agenda draws as a marked list
The kvk-boards seed MUST configure the KCC page's Agenda with `agendaLayout: "marked"`.

#### Scenario: the KCC Agenda beside Mijn werk
- GIVEN the kvk-boards seed is loaded
- WHEN sanne.verhoeven opens the KCC page
- THEN each Agenda row reads "<start> <title>" with its place below, after a bar at the row's start, as board kvk/Dashboard

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkKccAgendaIsMarked (phpunit, the seeded placement)
