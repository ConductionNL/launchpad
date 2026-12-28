# admin-templates delta

## ADDED Requirements

### Requirement: REQ-TMPL-025 Use this template makes a normal dashboard

The system SHALL offer, in More's Dashboards column beside New dashboard and under the same rule, "New from a
template", which lists the templates the gallery offers the person (REQ-TMPL-018). "Use this template" SHALL create a
normal personal dashboard from the chosen template, named after it, with its widgets, and open it. A template SHALL
never be served as a live dashboard.

#### Scenario: Opening Launchpad makes no copy

- GIVEN an admin template targeting group `werkdag`
- WHEN a new member of `werkdag` opens Launchpad
- THEN no dashboard is made from the template

## REMOVED Requirements

### Requirement: Template Distribution on First Access (REQ-TMPL-005)

Reason: opening Launchpad never makes a copy of a template any more (REQ-TMPL-025, "Opening Launchpad makes no copy").
`TemplateService::getApplicableTemplate()` is gone.

### Requirement: REQ-TMPL-021 One rule picks the template when several target the same group

Reason: no template is picked for a visit any more. Several templates for one group are all offered in the gallery
(REQ-TMPL-018).
