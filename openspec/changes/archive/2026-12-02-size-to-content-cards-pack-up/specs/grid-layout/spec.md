## ADDED Requirements

### Requirement: Cards that keep their content's height pack upward
In view mode, a dashboard with a placement that sets `content.sizeToContent: true` MUST pack its cards upward, so the
cards under a card that is shorter than its authored rows move up to it. A dashboard without such a placement, and any
dashboard in edit mode, MUST keep its cards on their rows as before.

#### Scenario: the KCC page's second row closes up
- GIVEN a dashboard whose first-row cards set `sizeToContent` and are shorter than their six authored rows
- WHEN it shows in view mode
- THEN the second row of cards starts one grid gap under the tallest first-row card

#### Scenario: a dashboard without size-to-content cards
- GIVEN a dashboard where no placement sets `sizeToContent`
- WHEN it shows
- THEN every card stays on its authored row
