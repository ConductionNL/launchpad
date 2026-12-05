## ADDED Requirements

### Requirement: a seed file can carry its change date as an offset

The demo seed's `files` entry MAY carry `modified`, a map from file name to a time relative to now as PHP strtotime reads it. Each seed run MUST set the change time of every named file that has a readable entry, new or existing, and MUST leave the others alone.

#### Scenario: the Team files of the department dashboard
- GIVEN `modified: { "Besluit kapvergunning Molenweg 4.docx": "today 10:12", "Planning Havenpark Q4.xlsx": "-10 days 09:20" }`
- WHEN the seed runs on 5 October 2026
- THEN the first file changed on 5 October at 10:12 and the last on 25 September at 09:20

#### Scenario: no entry
- GIVEN a file without a `modified` entry
- THEN its change time is not touched
