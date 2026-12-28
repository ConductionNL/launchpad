# Tasks

- [x] 1. Register schemas `AcknowledgementReceipt` and `AcknowledgementRequest` in launchpad's register
- [x] 2. Repair step that copies existing receipts once, without secrets or tokens
- [ ] 3. (audience stored on each report and refreshed hourly by RefreshAcknowledgementRequestsJob; pending and overdue in the template still to do) Report template `acknowledgements` in launchpad's register configuration
- [ ] 4. Parity test: the template's figures equal `AcknowledgementService::report()` on a fixture
- [ ] 5. Report and CSV routes answer from the engine render; the frontend reads it
- [ ] 6. Remove the old report code, its routes and tests; gate-119's count does not rise
- [ ] 7. Archive this change into the dashboard-acknowledgements spec
