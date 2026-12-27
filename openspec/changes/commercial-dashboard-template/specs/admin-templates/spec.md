## ADDED Requirements

### Requirement: REQ-TMPL-031 A chart, meter or object table of a missing app hides
A `chart`, `gauge` or `object-table` placement with `hideWhenUnavailable: true` SHALL hide when its register is not on
the instance, as an `object-list` or `stat` does (REQ-TMPL-022). A chart's source is its `dataSource`; a meter's is its
`source`, or the source of its first segment; an object table's is its `source`. The page's server answer
(REQ-TMPL-022c) SHALL read the same source.

#### Scenario: Commercieel on an instance without shillinq
- GIVEN the `commercieel` template installed where pipelinq is and shillinq is not
- WHEN a member of `conduction-medewerkers` opens Commercieel
- THEN the revenue chart, the overdue invoices table, the invoice figures and the meter are not shown
- AND the pipeline figures, the pipeline per stage and the lead tables are shown

@e2e exclude Needs an instance without shillinq; pinned by sourceAvailability.spec.js and HideableSourceAnswersTest.

### Requirement: REQ-TMPL-032 The shipped template `commercieel` follows board conduction/LpCommercial
LaunchPad SHALL ship a template `commercieel` (Dutch, with English texts) that reproduces board
`conduction/LpCommercial` from configuration only, over pipelinq and shillinq. Like every shipped template it
targets nobody in its definition; it is installed for group `conduction-medewerkers` (`--group`), never as default. Every widget except the title SHALL hide when its app is
missing, and no block SHALL show made-up numbers.

#### Scenario: What the page holds
- GIVEN the template's definition
- THEN it holds a title with a sentence of counts, four figures (Omzet deze maand, Openstaande facturen, Pijplijnwaarde, Gewonnen), the meter Prognose tegenover doel, the charts Omzet per maand and Pijplijn per fase, and the tables Facturen te laat, Grootste open leads and Gewonnen en verloren

@e2e exclude Definition only; pinned by ShippedTemplateServiceTest.

#### Scenario: The sales lead opens Commercieel
- GIVEN pipelinq and shillinq with the `conduction` example sets, and the template installed
- WHEN a member of `conduction-medewerkers` opens Commercieel and chooses Kwartaal
- THEN Gewonnen and the table Gewonnen en verloren follow the quarter
- AND Pijplijn per fase shows each stage's open value with a darker bar weighted by the stage's chance

@e2e exclude Needs pipelinq and shillinq data on the instance; pinned by ShippedTemplateServiceTest.

#### Scenario: Won and lost leads count by the day they closed
- GIVEN a lead won in the quarter and moved to another stage afterwards
- WHEN a member of `conduction-medewerkers` opens Commercieel and chooses Kwartaal
- THEN Gewonnen counts the lead by its `wonAt`
- AND the table Gewonnen en verloren orders and dates its rows by `closedAt`

@e2e exclude Needs pipelinq data on the instance; pinned by ShippedTemplateServiceTest.
