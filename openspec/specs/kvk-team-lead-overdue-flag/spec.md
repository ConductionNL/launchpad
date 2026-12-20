# kvk-team-lead-overdue-flag Specification

## Purpose
Board kvk/LpTeamLead "Werkvoorraad per medewerker": a person with cases over their deadline has a red bar and the
overdue count, grey, before the open count ("1 6"). The footnote explains it: "Het eerste getal is het aantal over tijd."
nextcloud-vue #2680 added the generic bar-list option `dataSource.groupBy.flag` (default off).

## Requirements

### Requirement: the team lead's workload list shows overdue cases per person

The kvk teamleider "Werkvoorraad per medewerker" placement MUST flag, per assignee, the open cases whose deadline lies
before today, so a person with overdue cases has a red bar and the overdue count before the open count.

#### Scenario: one overdue case
- GIVEN Iris Brouwer has 6 open cases of which 1 has a deadline before today
- WHEN Ruud opens his start page
- THEN Iris Brouwer's bar is red and reads "1 6"
- AND the footnote reads "Balk: open zaken. Het eerste getal is het aantal over tijd; Petra en Lotte dragen de ambtshalve zaken en de deponeringen."
