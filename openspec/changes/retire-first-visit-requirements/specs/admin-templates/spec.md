## REMOVED Requirements

### Requirement: REQ-TMPL-010
**Reason**: Superseded by `organisation-default-is-a-normal-dashboard`. Opening Launchpad no longer serves or copies a template.
**Migration**: A member starts from a template through New from a template (REQ-TMPL-025).

### Requirement: REQ-TMPL-019
**Reason**: Superseded by `organisation-default-is-a-normal-dashboard`. A user who owns nothing is no longer given a copy of a default template on a visit.
**Migration**: The dashboard a visit opens is resolved by REQ-DASH-018; the `@spec` anchors that named REQ-TMPL-019 now point there.
