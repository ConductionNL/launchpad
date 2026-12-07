# A dashboard address may name its uuid

## Why
`/dashboards/:id` passed the route parameter straight to `GET /api/dashboard/{id}`, whose
controller takes an `int`. A uuid was cast to its leading digits: `/dashboards/3f6b2d84-...`
opened dashboard 3, or none, depending on the instance. Uuids are the stable name of a
dashboard across instances (seeds, links in demos and docs), ids are not.

## What changes
- The store resolves an address to a dashboard id: a uuid through the caller's dashboards,
  a numeric id as before, anything else is left alone (the resolved dashboard stays).

## Impact
Frontend only (`src/stores/dashboard.js`). Numeric addresses behave as before.
