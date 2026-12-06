# Delta for demo-seed

## ADDED Requirements

### Requirement: The zuiddrecht Start dashboard shows one count card per app under "My work"
The zuiddrecht seed's Start dashboard MUST place, under its "My work" heading, one `stat` card each for dossiq,
pipelinq, decidiq and Tasks, in that order, in one row. The dossiq card MUST count the open dossiq cases from
OpenRegister and MUST hide when that source is not available.

#### Scenario: The four cards are seeded
- GIVEN the zuiddrecht-boards seed is loaded
- WHEN the Start dashboard's placements are read
- THEN it has four `stat` placements labelled dossiq, pipelinq, decidiq and Tasks

#### Scenario: The dossiq card counts live
- GIVEN the same dashboard
- WHEN the dossiq card is read
- THEN its source is register dossiq, schema case, metric count
