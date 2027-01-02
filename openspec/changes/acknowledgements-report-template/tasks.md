# Tasks

- [x] 1. Register schemas `AcknowledgementReceipt` and `AcknowledgementRequest` in launchpad's register
- [x] 2. Repair step that copies existing receipts once, without secrets or tokens
- [x] 2a. New receipts are written into the register too, once the copy has finished (AcknowledgementReceiptStore::recordNew)
- [x] 2b. Spec delta for the template and the register objects (REQ-ACK-013, REQ-ACK-014)
- [x] 3. Report template `acknowledgements` in launchpad's register configuration (audience stored on each report and refreshed hourly by RefreshAcknowledgementRequestsJob; pending and overdue through the engine's `difference` section)
- [x] 4. Parity test: the template's figures equal `AcknowledgementService::report()` on a fixture (the template's declarations against the old code; the engine render of the same fixture in an integration run)
- [ ] 5. Report and CSV routes answer from the engine render; the frontend reads it
- [ ] 6. Remove the old report code, its routes and tests; gate-119's count does not rise
- [ ] 7. Archive this change into the dashboard-acknowledgements spec
