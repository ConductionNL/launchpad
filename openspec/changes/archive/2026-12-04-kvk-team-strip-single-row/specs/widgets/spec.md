## ADDED Requirements

### Requirement: REQ-WDG-058 A placement can lay its card out as one row
A placement with `content.singleRow: true` MUST render its card as one row (CnWidgetWrapper `singleRow`) and MUST show
the widget's header note right after the title. Without it the card MUST stay stacked with the note among the actions.

#### Scenario: Team strip
- GIVEN the kvk registratie team strip with `singleRow: true`
- WHEN the people widget reports "11 collega's, 9 aanwezig"
- THEN the card is single-row and the note sits after the title, not among the actions

#### Scenario: Default
- GIVEN a placement without `singleRow`
- THEN the card is stacked and the note sits among the header actions, as before
