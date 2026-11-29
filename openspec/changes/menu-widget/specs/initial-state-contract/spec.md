# Delta: initial-state-contract

## REMOVED Requirements

### Requirement: The workspace carries the org navigation (REQ-INIT-007)

**Reason**: there is no organisation menu rail beside the dashboards any more; the menu is a Menu widget on a dashboard
(menu-widget, REQ-MENU-013), and its tree arrives with the dashboard's placements like every widget's.

**Migration**: none; the Workspace page stops carrying the optional key `orgNavigation`, which a client already treated
as missing.
