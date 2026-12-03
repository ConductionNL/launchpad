# Design

The server already resolves a slug address to a dashboard and hands both the canonical path (`deepLinkPath`) and the
dashboard's uuid (`activeDashboardId`) to the page. The page is named only when both agree with what is on screen:
the route's `pathMatch` segments equal the resolved path (slashes trimmed) and the active dashboard's uuid equals the
resolved uuid. A stale or unknown slug, the start page (no `pathMatch`, even though the server also sends the start
dashboard's slug) and a dashboard switched to afterwards stay unnamed, as before.
