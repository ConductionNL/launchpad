## ADDED Requirements

### Requirement: The read-receipt report is a report template on OpenRegister's engine (REQ-ACK-013)

The read-receipt report of an announcement MUST be the report template `acknowledgements`, shipped in launchpad's register configuration and rendered by OpenRegister's report engine. Launchpad MUST NOT keep report code of its own once the template gives the same figures.

#### Scenario: The template gives the same figures

- GIVEN a fixture of receipts and requests, and the figures `AcknowledgementService::report()` produces for it
- WHEN the template `acknowledgements` renders through the engine for the same announcement key and content version
- THEN every figure equals the old output, or this change names each deliberate difference

#### Scenario: Pending and overdue come from the engine

- GIVEN a request object listing the audience of one announcement version, and receipts from part of that audience
- WHEN the template renders its `pending` and `overdue` sections
- THEN `pending` counts the audience members with no receipt for the same announcement key and content version, and `overdue` counts those members only when the request's deadline lies before today
- AND neither count is stored by launchpad

Deliberate differences from `AcknowledgementService::report()`: the old `overdue` is a yes/no flag for the announcement, the template's `overdue` is the number of readers still pending past the deadline (non-zero exactly when the old flag is true and someone is pending); the template's `acknowledged` counts every receipt of the version, the old `acknowledgedCount` only receipts of readers in the current audience.

#### Scenario: The screen and the route read the engine

- GIVEN the read-receipt report in launchpad
- WHEN a user opens it, or a caller asks for its figures or a CSV export
- THEN the figures come from the engine render, exports and schedules use the engine's writers, and the user's read rights limit what is counted

#### Scenario: The app's own report code is gone

- GIVEN launchpad main after this change
- WHEN the tree is searched for `AcknowledgementReport` and the report part of `AcknowledgementService`
- THEN they no longer exist, their routes are removed or answer from the engine render, and gate-119's count for the app is not higher

### Requirement: Read confirmations are objects in the launchpad register (REQ-ACK-014)

Every read confirmation MUST be an `acknowledgement_receipt` object in the launchpad register, holding only `announcementKey`, `contentVersion`, `userId` and `acknowledgedAt`. The resolved audience of each announcement version MUST be an `acknowledgement_request` object, so the template can subtract the receipts from it.

#### Scenario: Existing confirmations are copied once

- GIVEN read confirmations stored in launchpad's own table
- WHEN the repair step runs on an existing instance
- THEN each confirmation becomes one receipt object, a failed save stops the copy at the last copied row so the next run continues there, and no secret, token or password is copied

#### Scenario: A new confirmation reaches the register

- GIVEN the one-off copy has finished
- WHEN a user confirms an announcement for the first time
- THEN the receipt is written into the register as well as the table, and a failed register write does not fail the confirmation
- AND before the copy has finished, the new receipt is left for the copy to bring over, so it is never stored twice

#### Scenario: A repeated confirmation writes nothing

- GIVEN a user has already confirmed this content version
- WHEN the user confirms it again
- THEN no new receipt is written, to the table or to the register

#### Scenario: The audience is kept current

- GIVEN an announcement that asks for confirmation
- WHEN its report is read, or the hourly refresh job runs
- THEN the `acknowledgement_request` object for that announcement key and content version holds the audience and deadline resolved at that moment, under the same id every time
