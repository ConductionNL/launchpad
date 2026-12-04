# Proposal: deep-link-address-in-first-load

## Why

A dashboard opened by its address (`/dashboards/<id or uuid>`, REQ-ROUTE-003:
the "copy link" address, bookmarks, links from other apps) rendered the
reader's default dashboard first. The page route's deep-link resolution only
knew slug-chains, so the server carried the default dashboard in the initial
state; the store then switched to the addressed one after the first load,
one serial request wave later (`GET /api/dashboard/{id}` + activate, then the
addressed board's own reads). On the sandbox reference stack the addressed
board's reads started ~190 ms after the default board's.

## What

`PageController::resolveDeepLink` recognises `dashboards/<id or uuid>` and
matches it against the visible dashboards the page has already read, so the
first load carries the addressed dashboard (same visibility rule as the
by-id read). The store's address check then finds it active and does not
switch. Anything else still goes through the slug-chain resolver; an unknown
or invisible address still falls back to the default resolver.
