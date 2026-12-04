## ADDED Requirements

### Requirement: The kvk lead time per case type counts the cases closed in the past month
The kvk team lead's "Doorlooptijd per zaaktype" widget MUST read dossiq's metrics with `breakdownClosedWithin=1m`.

#### Scenario: a case closed long ago does not set a bar
- GIVEN the kvk example set, where HR-2025-0211 closed 516 days ago after 182 days
- WHEN ruud.hofstede opens Mijn team
- THEN "Doorlooptijd per zaaktype" has no bar for Deponering jaarrekening
