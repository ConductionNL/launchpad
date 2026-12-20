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

### Requirement: REQ-TMPL-025 Use this template makes a normal dashboard

The system SHALL offer, in More's Dashboards column beside New dashboard and under the same rule, "New from a
template", which lists the templates the gallery offers the person (REQ-TMPL-018). "Use this template" SHALL create a
normal personal dashboard from the chosen template, named after it, with its widgets, and open it. A template SHALL
never be served as a live dashboard.

#### Scenario: A member of a targeted group starts from the template

- GIVEN an admin template "Mijn werkdag" targeting group `werkdag`
- AND personal dashboards are allowed
- WHEN a member of `werkdag` chooses New from a template and then Use this template on "Mijn werkdag"
- THEN a personal dashboard "Mijn werkdag" owned by the member, with the template's widgets, opens
- AND the template itself is unchanged

#### Scenario: Someone outside the group is not offered the template

- GIVEN an admin template targeting group `werkdag`
- WHEN someone outside `werkdag` opens New from a template
- THEN the template is not listed
- AND forking it by uuid answers 404

#### Scenario: Opening Launchpad makes no copy

- GIVEN an admin template targeting group `werkdag`
- WHEN a new member of `werkdag` opens Launchpad
- THEN no dashboard is made from the template

## REMOVED Requirements

### Requirement: REQ-TMPL-019 A member is shown their template on the first visit

Reason: an admin template is no longer served as a live dashboard; the organisation or group default is.

### Requirement: Template Distribution on First Access (REQ-TMPL-005)

Reason: opening Launchpad never makes a copy of a template any more (REQ-TMPL-025, "Opening Launchpad makes no copy").
A member starts from a template through New from a template; what opens first is the organisation or group default.
Copies made before this change stay the members' own dashboards.

### Requirement: Template Group Resolution (REQ-TMPL-010)

Reason: it governed which template a first visit handed out, and nothing is handed out on a visit now. Who is offered a
template in the gallery is REQ-TMPL-018's audience rule, which reads the user's groups at request time.

### Requirement: REQ-TMPL-021 One rule picks the template when several target the same group

Reason: no template is picked for a visit any more. Several templates for one group are all offered in the gallery;
when the migration (REQ-TMPL-024) meets several live templates for one group, the oldest becomes its default.
