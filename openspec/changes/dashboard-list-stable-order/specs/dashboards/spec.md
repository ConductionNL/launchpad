# dashboards delta: dashboard-list-stable-order

## ADDED Requirements

### Requirement: Dashboards created in the same second keep their creation order

Dashboard lists ordered by creation time MUST break a tie on the creation timestamp by the dashboard id, ascending, so dashboards created in the same second are listed in the order they were created, on every supported database.

#### Scenario: Two child pages made in one go
- GIVEN the group dashboard "HR" with the children "Onboarding" and then "Vacation rules", created in the same second
- WHEN Sanne opens the dashboard switcher and expands "HR" on PostgreSQL
- THEN "Onboarding" is listed before "Vacation rules", on every load
