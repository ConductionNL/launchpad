# Design: signed-in-start-opens-own-start-page

`PageController::start()` calls `index()` with no deep link for a signed-in
user instead of `index(deepLink: 'start')`. `index()` then runs
`resolveActiveDashboard()`, step 1 of which is the user's chosen start page.

The client already follows the server: it opens `activeDashboardId` and
normalises the address to `deepLinkPath`, so the address bar shows the opened
dashboard's own slug chain (or `/start` when the generic start page opened).

Trade-off: a user with their own start page who opened the generic start page
and reloads lands on their own page. That is what the root does too, and the
generic page stays one click away in the menu.
