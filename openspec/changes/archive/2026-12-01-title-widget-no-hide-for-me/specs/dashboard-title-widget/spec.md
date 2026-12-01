## MODIFIED Requirements

### Requirement: The title widget cannot be removed, duplicated or hidden (REQ-TTL-003)
The reader cog with "Hide for me" SHALL NOT render on the title widget, also when its placement is not flagged
compulsory.

#### Scenario: a seeded title on a shared dashboard
- GIVEN a member views a group dashboard whose title placement has isCompulsory 0
- WHEN the page renders
- THEN the title widget shows no "Widget options" cog
