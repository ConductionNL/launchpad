## ADDED Requirements

### Requirement: The kvk team lead figure shows the processing time to one decimal

The kvk board seed's figure "werkdagen doorlooptijd" SHALL read `summary.avgDaysDecimal` of Dossiq's processing-time
metrics.

#### Scenario: the team lead page
- GIVEN the kvk demo with its example set installed
- WHEN Ruud opens the team lead page
- THEN the figure "werkdagen doorlooptijd" reads 3,4
