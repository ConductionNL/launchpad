# admin-settings Delta: admin-page-carries-its-first-reads

## ADDED Requirements

### Requirement: The admin page carries its first reads (REQ-ADM-040)

The admin settings page SHALL carry, in its initial state, the answers of the reads it makes as it mounts: the admin
settings, the setup wizard's state, the footer settings, where the former organisation menu went, the dashboards of
every group the page lists and the admin tour's completed and paused preferences. Each SHALL be the answer the endpoint
gives the viewer, with its status, made through the same controller action. The settings, the wizard state and the
footer settings SHALL be carried only for a viewer who holds the Launchpad admin setting. A read the
endpoint refuses or that fails SHALL be left out, so the page asks for it. The page SHALL answer the first matching
request of each from what it carries, once; every later request SHALL ask the server.

#### Scenario: An administrator opens the admin page

- **GIVEN** Noor is an administrator
- **WHEN** she opens `/settings/admin/launchpad`
- **THEN** the page sends none of `GET /api/admin/settings`, `GET /api/admin/setup-wizard/state`,
  `GET /api/admin/footer-settings`, `GET /api/admin/org-navigation`, `GET /api/dashboards/group/default` and the two
  `GET /api/preferences/admin-walkthrough-*` requests, and shows the settings it carries

#### Scenario: A delegate without the admin setting

@e2e exclude the suite has no delegated-admin account; which reads a viewer without the admin setting carries is asserted by AdminApiReadsTest::testWithoutTheAdminSettingTheSettingsAndWizardStayOut

- **GIVEN** Pieter may manage announcements only
- **WHEN** he opens the admin page
- **THEN** the page carries neither the settings, the wizard state nor the footer settings, and asking for them is
  refused as before
