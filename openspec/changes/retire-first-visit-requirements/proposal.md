# The specs stop describing a template handed out on a visit

## Why
`organisation-default-is-a-normal-dashboard` removed the first-visit hand-out: opening Launchpad never serves or copies
a template, and a member starts from one through New from a template (REQ-TMPL-025). Three places still described the
old behaviour. REQ-TMPL-010 and REQ-TMPL-019 were still in admin-templates, and code anchored to REQ-TMPL-019. The
admin-settings scenario under REQ-ASET-004 said a new member gets the template copy on first access, and its e2e test
asserted that. The template install command told the administrator that members see the template read-only when
personal dashboards are off, which the code no longer does.

## What changes
- REQ-TMPL-010 and REQ-TMPL-019 are removed from admin-templates. The `@spec` anchors in `VisibleDashboards.php` and its
  test point at REQ-DASH-018, and the dashboards spec drops the template step (1b).
- REQ-ASET-004's scenario becomes "A new template makes no copy when a member opens LaunchPad". Its e2e test checks
  that neither a member with a dashboard nor a new member gets a copy.
- The REQ-ASET-005 and REQ-ASET-006 template-copy tests make their copy with `legacyCopy`, the helper the other suites
  use for copies from before the hand-out was retired, instead of a first visit.
- `occ launchpad:template:install` with personal dashboards off says members cannot start a dashboard from the
  template until personal dashboards are allowed. The cli-commands spec says the same.
- The re-sync requirement no longer names the removed first-access distribution.

## Out of scope
- `TemplateService::createDashboardFromTemplate()` still has no caller in `lib/`; removing it is a separate change.

Story: ConductionNL/launchpad#4929.
