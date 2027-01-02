# Acknowledgement and receipt reports as a report template

## Why

Launchpad computes the read-receipt report of a mandatory-read widget itself:
`AcknowledgementService::report()` and `listAcknowledged()`, `AcknowledgementReport`, the CSV route and
the receipts in launchpad's own `AcknowledgementMapper` table. OpenRegister's report engine now computes,
exports and schedules report figures in one place, including counts over the audit trail
(openregister#17183). Story launchpad#4748 moves this report onto that engine.

## What changes

- Receipts become objects of a launchpad register schema `AcknowledgementReceipt`
  (`announcementKey`, `contentVersion`, `userId`, `acknowledgedAt`). New receipts are written there only.
- A repair step copies the existing rows once. The old table is dropped in the following release.
- A report template `acknowledgements` in launchpad's register configuration gives, per announcement key
  and content version: the acknowledged count, the pending count, the deadline and overdue flag, and one
  row per audience member with status and acknowledgement time.
- The report and CSV routes answer from the engine render (json and csv), and the frontend reads it.
- The old report code and its tests are removed. A parity test on a fixture first proves the template's
  figures equal the old output.

## Open point

Pending is `audience − acknowledged`. The audience comes from dashboard placements and shares, which are
not register objects, so the engine cannot derive it from receipts alone. The plan is to store the
resolved audience on an `AcknowledgementRequest` object (one per announcement key and content version),
refreshed when a placement or share changes, so the template can subtract receipts from it.
