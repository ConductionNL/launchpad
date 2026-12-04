## ADDED Requirements

### Requirement: The kvk Dashboard marks a case waiting on the company grey
The kvk story's Dashboard "Mijn werk" placement SHALL configure `rowMark.mutedWhen` on `pauseWaitingOn` not empty.

#### Scenario: A paused case
- GIVEN a case of the user with `pauseWaitingOn` "initiator" and a deadline within 7 days
- WHEN the kvk Dashboard renders Mijn werk
- THEN that row draws the muted bar, not the warning bar
