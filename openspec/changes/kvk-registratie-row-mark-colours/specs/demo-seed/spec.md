## ADDED Requirements

### Requirement: The kvk registratie work queue marks use the KVK red and orange
The kvk-boards seed SHALL set `--cn-row-mark-overdue` and `--cn-row-mark-soon` on the registratie page's
"Mijn werkvoorraad" placement to the KVK negative and warning tokens, each with the theme colour as fallback.

#### Scenario: Board colours on the work queue marks
- **GIVEN** the kvk-boards seed and the kvk token set
- **WHEN** a case in "Mijn werkvoorraad" is overdue
- **THEN** its row mark is rgb(188, 63, 56)
- **AND** a case due within a week has a mark of rgb(245, 102, 0)
