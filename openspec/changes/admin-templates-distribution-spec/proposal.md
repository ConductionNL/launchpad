# The admin-templates spec describes how templates reach users today

## Why
The scenarios of REQ-TMPL-005 and REQ-TMPL-021 name `TemplateService::getApplicableTemplate()` and describe a template
being copied for a user on their first visit. That method no longer exists in `lib/`. Since
`organisation-default-is-a-normal-dashboard`, `DashboardService::tryCreateFromTemplate()` only provisions a personal
dashboard from role defaults, and says on purpose that a template is never copied behind the user's back on a read. A
test written from the scenarios would assert behaviour that was removed, and gate 19 reports them as missing a test.

## What changes
- REQ-TMPL-005 and REQ-TMPL-021 and their eight scenarios are removed from `openspec/specs/admin-templates/spec.md`,
  with a note under "Removed requirements" saying where the behaviour went.
- REQ-TMPL-025 (Use this template makes a normal dashboard) is synced into the main spec. It is the requirement the
  removal points to, and `template-reaches-member.spec.ts` already carries its `@e2e` tags.
- The purpose paragraph and the implementation notes stop saying templates are distributed on first access.

## Trace of how a template reaches a user today
- Opening Launchpad: `DashboardService::tryCreateFromTemplate()` provisions a personal dashboard from the user's role
  defaults, or answers null. No template is read.
- Starting from a template: New from a template in the gallery, then Use this template (REQ-TMPL-025).
- `TemplateService::createDashboardFromTemplate()` has no caller in `lib/` (its `@orphaned-write-capability` note says
  the e2e re-sync and permission suites still use it). Removing it is a separate change.

## Out of scope
- REQ-TMPL-010 and REQ-TMPL-019 are also removed by `organisation-default-is-a-normal-dashboard`, but code and other
  specs still link to REQ-TMPL-019's anchor. REQ-TMPL-019 carries a note for now; retiring it, the anchors and the
  stale first-access scenario in `admin-settings` (REQ-ASET-004) is its own change.
