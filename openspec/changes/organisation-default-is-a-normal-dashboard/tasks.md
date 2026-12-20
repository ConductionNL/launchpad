# Tasks: organisation-default-is-a-normal-dashboard

- [x] 1. OpenSpec change: proposal, design, spec deltas.
- [x] 2. Migration: `AdminTemplateMigration` + `occ launchpad:migrate-admin-templates [--dry-run]`, unit tests for
      every row of the design table, idempotency and dry run.
- [x] 2b. Run the migration once on upgrade (repair step after the code paths of task 3 are gone).
- [x] 3. Resolution: drop the template rung from `resolveRoleLayoutOrDefaultGroupDashboard` and the page shell's
      `resolveTemplateOrGroupShared`; one order for both. Tests: the list and `/apps/launchpad` agree.
- [ ] 4. Gallery: `admin_template` rows are offered as starting points only; "use template" creates a normal dashboard.
- [x] 5. Portal-only users: `portal_groups` config, no dashboard, no navigation entry.
- [x] 7. The default badge sits on what `/apps/launchpad` opens (pin, else `startUuid`).
- [ ] 6. Remove dead code: `adminTemplateAccessLevel`, `ApplicableTemplatePicker` as a server of live dashboards, the
      admin-template UI in settings. Admin settings "Groepsdashboards" sets organisation and group defaults (board in
      design-system first).
- [ ] 8. Verify live on Nextcloud 35: migration result, list and `/apps/launchpad` agree, portal-only user.
