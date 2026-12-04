# Design
The dashboard look (REQ-THM-001) already paints a per-dashboard background on the dashboard region; the seed simply
did not expose it. `DemoSeedDashboards::applyFields` sets it only when the key is present and normalises it with
`DashboardLook::normaliseHex` (an invalid value refuses the seed). Zuiddrecht and La Frankendesk seeds carry no key.
