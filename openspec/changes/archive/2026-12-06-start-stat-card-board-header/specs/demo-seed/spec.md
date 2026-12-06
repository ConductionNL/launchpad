# Delta for demo-seed

## ADDED Requirements

### Requirement: The zuiddrecht Start dashboard's "My work" cards follow the board's card layout
The zuiddrecht seed's Start dashboard stat cards MUST carry their icon at the start, the horizontal layout and a
"<app> · <what>" label, and the dashboard's customCss MUST pad those cards 20px.

#### Scenario: The cards are seeded with the board labels
- GIVEN the zuiddrecht-boards seed is loaded
- WHEN the Start dashboard's stat placements are read
- THEN their labels are "dossiq · Cases", "pipelinq · Customer contact", "decidiq · Decision-making" and "Tasks · From all apps"

#### Scenario: The card padding is scoped to the dashboard
- GIVEN the zuiddrecht-boards seed is loaded
- WHEN the Start dashboard's customCss is read
- THEN it holds a 20px padding rule for wrapper content that contains a `.cn-kpi-card`, scoped to that dashboard
