## ADDED Requirements

### Requirement: The kvk Dashboard row bars follow the board
The kvk seed SHALL colour the row bars of the `kcc` dashboard's "Mijn werk" and "Vragen van het KCC" cards through
placement variables only.

#### Scenario: an overdue case on Mijn werk
- GIVEN Sanne has a case whose deadline has passed
- WHEN the kvk Dashboard renders
- THEN its Mijn werk bar is the kvk negative colour (#bc3f38)

#### Scenario: an urgent KCC question
- GIVEN Sanne has a ticket whose SLA deadline has passed
- WHEN the kvk Dashboard renders
- THEN its Vragen van het KCC bar is the kvk warning colour (#f56600)
