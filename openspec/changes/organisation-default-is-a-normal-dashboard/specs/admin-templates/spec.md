# admin-templates delta

## ADDED Requirements

### Requirement: REQ-TMPL-024 Live admin templates migrate to normal shared dashboards
The system SHALL provide `occ launchpad:migrate-admin-templates` that converts every admin template that is served as
a live dashboard into a group-shared dashboard, keeping its placements, publication state and permission level. The
command SHALL support `--dry-run`, which reports the plan and writes nothing, and SHALL be idempotent.

#### Scenario: A targeted template becomes the dashboard of its groups
- GIVEN an admin template "Sales" targeting groups `sales` and `support`
- WHEN the migration runs
- THEN "Sales" is a group-shared dashboard for `sales` with the same uuid and placements
- AND a group-shared copy with the same placements exists for `support`
- AND each is the default of its group

#### Scenario: A targeted template becomes the default of its groups
- GIVEN an admin template "Vandaag" targeting `conduction-medewerkers`
- AND `conduction-medewerkers` already has another default group dashboard
- WHEN the migration runs
- THEN "Vandaag" is the only default group dashboard of `conduction-medewerkers`
- AND a member of `conduction-medewerkers` still opens "Vandaag", now listed in their switcher

#### Scenario: Two templates target one group
- GIVEN admin templates "A" (older) and "B" (newer) both targeting `staff`
- WHEN the migration runs
- THEN both are group dashboards of `staff`
- AND only "A" is the default of `staff`

#### Scenario: An untargeted default template becomes the organisation default
- GIVEN an untargeted admin template with `isDefault`
- WHEN the migration runs
- THEN it is a group-shared dashboard for the `default` group and the organisation default

#### Scenario: An untargeted non-default template stays a gallery template
- GIVEN an untargeted admin template without `isDefault`
- WHEN the migration runs
- THEN it is unchanged

#### Scenario: A dry run writes nothing
- WHEN the migration runs with `--dry-run`
- THEN it reports what each template would become
- AND no row is written

#### Scenario: A second run does nothing
- GIVEN the migration has run
- WHEN it runs again
- THEN it reports nothing to migrate

## REMOVED Requirements

### Requirement: REQ-TMPL-019 A member is shown their template on the first visit
Reason: an admin template is no longer served as a live dashboard; the organisation or group default is.
