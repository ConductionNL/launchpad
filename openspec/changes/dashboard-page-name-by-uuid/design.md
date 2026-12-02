# Design
`pageName` accepts the active dashboard when `String(active.id)` or `active.uuid` equals the route parameter.
The route watcher already resolves a uuid through `openDashboard`/`dashboardIdForAddress`; only the name check
lagged behind. No server change.
