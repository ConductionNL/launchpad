# Proposal: signed-in-start-opens-own-start-page

## Why

#3290 made a signed-in request for `/apps/launchpad/start` render the
workspace on the dashboard with the slug `start` (the default group's start
page). That address is also where a signed-in user lands after logging in
and the address demo stories and measurements open, so every user with their
own start page (the "Set as default" choice, `default_dashboard_uuid`, which a
demo seed's `defaultFor` sets) got the organisation's generic start page
there instead of their own. A persona's page lost to the generic one.

## What

A signed-in `/start` opens the workspace exactly as the root
`/apps/launchpad/` does: the start-dashboard resolver (REQ-DASH-018) picks the
page, so the user's chosen start page wins and a user without one still gets
the default group's start page. The workspace then writes the opened
dashboard's own address in the address bar.

Generic: nothing is named after a demo. KvK needs no configuration beyond the
`defaultFor` its seed already carries.
