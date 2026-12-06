# Delta: admin-templates

## MODIFIED Requirements

### Requirement: REQ-RESYNC-001 Re-sync action pushes template updates to existing copies

Administrators MUST be able to push an updated admin template to its already-provisioned user copies via `POST /api/admin/templates/{id}/resync`, choosing a `strategy` of `overwrite` or `merge`. The action MUST be restricted to Nextcloud admins and MUST target only copies whose `basedOnTemplate` references the given template. Re-sync is an explicit, opt-in override of template copy independence (REQ-TMPL-006); first-access distribution (REQ-TMPL-005) MUST be unaffected.

A re-sync MUST write the change to each copy as a draft (publication-is-a-version, dashboards REQ-PUB-001): the copy gets one new version, and colleagues who read the copy keep the published version until it is published. A copy nobody else can see publishes the new version at once (dashboards REQ-PUB-002). With `publishCopies: true` (the re-sync window's "Publish all copies") every changed copy MUST publish its new version, inline and in the background job alike. A dry run MUST NOT publish.

#### Scenario: Admin re-syncs a template to existing copies

- GIVEN admin template id 1 has been provisioned to 12 users
- AND the admin has since added a widget and fixed a link on the template
- WHEN the admin sends `POST /api/admin/templates/1/resync` with body `{"strategy": "overwrite", "dryRun": false}`
- THEN the system MUST apply the template layout to all 12 provisioned copies
- AND the response MUST report the number of affected copies

#### Scenario: A re-sync writes a draft on a copy colleagues read

- GIVEN Pieter's copy of template 1 is shared with Jan and has version 4 published
- WHEN the admin re-syncs template 1 without `publishCopies`
- THEN Pieter's copy MUST hold a new version 5 with the template's change
- AND version 4 MUST stay published, so Jan still sees version 4

@e2e exclude pinned by PHPUnit TemplateResyncServiceTest::testAReSyncWritesADraftOnTheCopy

#### Scenario: Publish all copies

- GIVEN Pieter's copy of template 1 is shared with Jan and has version 4 published
- WHEN the admin chooses "Publish all copies" and pushes the change
- THEN version 5 MUST be published on Pieter's copy, so Jan sees the change

@e2e exclude pinned by PHPUnit TemplateResyncServiceTest::testPublishAllCopiesPublishesEachCopy and Vitest TemplateResyncModal

#### Scenario: Non-admin cannot re-sync

- GIVEN admin template id 1 exists with provisioned copies
- WHEN regular user "alice" sends `POST /api/admin/templates/1/resync`
- THEN the system MUST return HTTP 403
- AND no user copy MUST be modified

#### Scenario: Re-sync rejects a non-template dashboard

- GIVEN dashboard id 5 is a user dashboard (`type: "user"`), not an admin template
- WHEN the admin sends `POST /api/admin/templates/5/resync`
- THEN the system MUST return an error indicating "Not an admin template"
- AND no dashboards MUST be modified

#### Scenario: Invalid strategy is rejected

- GIVEN admin template id 1 exists
- WHEN the admin sends `POST /api/admin/templates/1/resync` with body `{"strategy": "replace-all"}`
- THEN the system MUST return HTTP 400
- AND only `overwrite` and `merge` MUST be accepted
