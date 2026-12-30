# LaunchPad integration tests (Newman / Postman)

This folder contains the Newman / Postman integration suite that
exercises every public OCS route declared in
[`appinfo/routes.php`](../../appinfo/routes.php). The collection is the
ADR-008 deliverable for end-to-end API contract coverage.

## Files

| File | Purpose |
|------|---------|
| `launchpad.postman_collection.json` | Postman 2.1 collection. 28 capability folders, 154 requests covering the 131 declared routes plus error-envelope branches. |
| `local.env.json` | Postman environment template. Set `baseUrl`, `adminUser`, `adminPassword` (and optionally `memberUser` / `memberPassword`). All other variables (`fixtureDashboardId`, `fixtureTileId`, ...) are populated at runtime by the fixture-setup folder. |
| `.coverage-check.js` | Internal Node script that asserts every route in `appinfo/routes.php` has at least one matching request in the collection. Run with `node tests/integration/.coverage-check.js` — exits non-zero on missing coverage. |

## How to run

The collection assumes a Nextcloud instance with the LaunchPad app
installed and reachable on `{{baseUrl}}` with the configured admin
credentials. The default `local.env.json` points at
`http://localhost:8080` with `admin:admin`.

```bash
# With Newman installed globally
newman run tests/integration/launchpad.postman_collection.json \
  --environment tests/integration/local.env.json

# Or via npx (recommended — no global install required)
npx --yes newman run tests/integration/launchpad.postman_collection.json \
  --environment tests/integration/local.env.json

# With Newman installed via composer:
composer test:integration
```

If the env credentials are different on your local box, use Newman's
`--env-var` flags to override the defaults inline:

```bash
npx newman run tests/integration/launchpad.postman_collection.json \
  --env-var baseUrl=http://nextcloud.local \
  --env-var adminUser=admin \
  --env-var adminPassword=secret \
  --env-var memberUser=regular \
  --env-var memberPassword=regular
```

## What is covered

131 routes grouped into 28 capability folders. Per-route assertions
follow this contract:

1. **At least one happy-path request per route** with status code +
   payload-shape assertions. For destructive endpoints (PUT / DELETE)
   the happy-path targets a freshly created fixture record.
2. **At least one error-envelope assertion per capability**, exercising
   either the documented 400 (validation), 403 (admin-gated), 404
   (unknown id), 401 (unauthenticated) or 409 (conflict) response.
3. Every request asserts the OCS-style error envelope (`{ "error": ... }`
   or `{ "message": ... }`) when the response code is 4xx, mirroring
   the contract in `lib/Controller/ResponseHelper.php`.
4. Soft status assertions (`pm.expect([200, 502, 503]).to.include(...)`)
   are used for upstream-network endpoints (RSS / iCal proxies) so CI
   without egress still passes the build.

### Capability folders

| Folder | Routes covered |
|---|---|
| Health + Metrics | `health#index`, `metrics#index`, `page#index` |
| Dashboards - Fixture setup | seeds `{{fixtureDashboardId}}` + `{{fixtureDashboardUuid}}` |
| Dashboards - Personal scope | list/visible/getActive/create/update/activate/tree/by-path |
| Dashboards - Publication state | publish/unpublish/schedule/fork |
| Dashboards - View event | viewEvent |
| Dashboards - Translations | list/create/update/destroy/setPrimary/resolved |
| Dashboards - Comments | index/create/update/destroy |
| Dashboards - Group scope | listGroup/createGroup/setGroupDefault/get/update/delete |
| Dashboards - Locks | acquire/heartbeat/release/get/forceRelease |
| Dashboards - Sharing | index/create/replace/destroy/searchSharees/revokeForRecipient |
| Dashboards - Reactions | add/get/remove/getByEmoji |
| Dashboards - Versions | list/create/fetch/restore |
| Dashboards - Metadata | get/set per-dashboard |
| Tiles | index/create/update/destroy |
| Widgets | listAvailable/items/news/calendar/addWidget/addTile/updatePlacement/removePlacement |
| Rules | get/add/update/delete |
| Files Widget | contents/upload/destroy |
| Files | createFile |
| Resources | upload/list/getResource |
| Feeds | getToken/regenerate/revoke/publicFeed |
| Templates | gallery/saveAsTemplate |
| People Widget | getUsers |
| Admin - Templates | list/create/preview-image/get/update/delete |
| Admin - Settings | get/update + footer-settings get/update |
| Admin - Groups | listGroups/updateGroupOrder |
| Admin - Setup Wizard | state/storage/complete |
| Admin - Roles | list/create/delete + getMyRole |
| Admin - Metadata Fields | list/create/get/update/delete |
| Admin - Analytics | top/summary/export/dashboardDetail |
| Admin - Cleanup | scan/purge |
| Admin - Org Navigation | get/update + position get/update |
| Admin - Bulk Operations | bulk-delete/move/status/reindex |
| Admin - Demo Showcases | index/install/destroy |
| Admin - Confluence Import | dry-run/import |
| Admin - Export / Import / Feeds | export/import/refresh-now |
| Admin - Forbidden for members | non-admin 403 branch tests |
| Auth - Unauthenticated rejection | no-auth 401 branch test |
| Dashboards - Fixture teardown | DELETE fixture + 404 second-delete |

## Test pollution strategy

The collection creates and deletes its own fixture dashboard
(`newman-fixture-<timestamp>`), tile, placement, comment, rule, role,
metadata field and template. The teardown folder runs at the end and
deletes the fixture even if upstream tests fail (Newman's `--bail` flag
is intentionally NOT set). Orphaned fixtures are easy to find and
remove with a `newman-fixture-*` grep on dashboard names.

## CI wiring

`.github/workflow-sync.yml` already passes
`enable-newman: true` to the reusable quality workflow. Any
`tests/integration/*.postman_collection.json` is picked up and run
automatically.

## When to update this collection

Every PR that changes a controller in `lib/Controller/` MUST also
update the matching request(s) in
`launchpad.postman_collection.json`. The reverse is also true: if you add
a route to `appinfo/routes.php`, add a request to the appropriate
capability folder before merging. Run
`node tests/integration/.coverage-check.js` locally to verify
coverage; missing routes fail the script with a non-zero exit.

## Deliberately not covered

**Dashboard comments.** The five requests that used to sit in a
`Dashboards - Comments` folder were removed: launchpad has no comments
implementation at all — no controller, no service, no route (nor attribute
route), no `launchpad_dashboard_comments` table and no migration creating one.
The endpoints returned 404 because there is nothing behind them, so the folder
was asserting against an API that was never built.

If comments are implemented later, re-add the folder alongside the controller —
per "When to update this collection" above.

`lib/actions.seed.json` is clean — it carries no `dashboard-comments.*` entries,
so there is nothing to prune alongside this. (An earlier version of this note
claimed otherwise. The four `dashboard-comments.*` entries do exist, but only in a
long-lived instance's *stored* action matrix — `occ config:app:get launchpad
actions` — left behind by an older seed. That is instance state, not shipped
configuration, and it is harmless: an action entry for a route that does not exist
authorizes nothing.)

**Feed tokens.** The five requests that used to sit in a `Feeds` folder were
removed for the same reason as comments: `appinfo/routes.php` declares no
`/api/feed/token`, no `/api/feed/token/regenerate` and no `/feed/{token}.xml`.
The feature is part-scaffolded — `FeedTokenTableBuilder` and its migration exist —
but there is no controller and no route, so every request 404'd and the `.xml`
assertions received Nextcloud's HTML error page.

`POST /api/admin/feeds/refresh-now` DOES exist and is still covered, under
`Admin - Export / Import / Feeds`.

## launchpad-api-reach-read and launchpad-api-reach-write

Every route of launchpad's own controllers in `appinfo/routes.php` (311 routes; the
`/api/v1/` aliases answer from the same controllers and are not counted twice).
`-read` holds the GET routes, `-write` the POST, PUT, PATCH and DELETE routes, one
folder per controller. `00 setup` creates the non-admin user `newman-reach-user` and
an app password per user; `99 teardown` revokes them. Each route gets:

- an anonymous call that must be refused (401/403); the public routes (shares,
  kiosk, embed SDK) assert their anonymous answer instead.
- a non-admin call: 403 where the route is admin-only, otherwise its answer.
- the admin call: status and body shape. Routes with an id are called with a
  made-up id (`missing_number` where the route only accepts digits), so they
  assert the error path; writes are sent with an empty body, so they assert the
  refusal of missing fields.
- brute-force protected and rate-limited routes get one anonymous call only.
  `GET /s/{token}/data` gets none: a made-up token counts as a failed share
  access, and together with the other public-share calls that pushes the
  existing collection's real share read into a 429. The existing collection
  covers that route with a real share.

Admin calls left out on purpose, because with an empty body they reset settings
of the shared instance or create records (their anonymous and non-admin calls
still run): setup#saveConfig, store#updateConfig, dashboardApi#createGroup,
dashboardApi#create, dashboardApi#setActiveDashboard,
dashboardApi#setDefaultDashboard, dashboardLockApi#forceRelease, kiosk#create
(non-admin too), activityReport#updatePolicy, admin#updateSettings,
sharingPolicy#update, sharingPolicy#updateLeaverHandover, actionMatrix#setMatrix,
admin#updateFooterSettings, publicStart#update, imageHost#update,
allowedSites#update, discoverableServices#update,
adminSettings#saveSearchShortcuts, adminCatalogue#setManagerGroup,
profileFields#saveDefinitions, admin#completeWizard, admin#refreshFeedsNow,
adminCleanup#purge, admin#export, summaryMail#update, analyticsOptOut#update,
hiddenWidgetsApi#showAll.

Found on a clean Nextcloud 34 + PostgreSQL 16 (7 Dec 2026): one 500, fixed with
this suite (`DELETE /api/widgets/{placementId}` for an unknown placement passed a
null dashboard id to the mapper).

## App passwords and the request budget

Newman's cookie jar keeps no Nextcloud session over plain http, so a request
that signs in with the login password verifies its slow hash every time. The
collections send `{{adminAppPassword}}` and `{{regularAppPassword}}` instead.
In CI, `seed.sh` creates those app passwords with `occ user:auth-tokens:add`,
writes them into `local.env.json` and warms the server; the committed file
holds the login passwords under the same keys, so a local run works without
the seed, only slower (`NEWMAN_APP_PASSWORDS=1` makes a local seed write them
too). Requests Nextcloud only accepts with the login password (user and group
provisioning, the app-password calls, the admin delegation save) keep it.

## A request over its budget is measured again

The shared quality workflow adds a `[budget]` assertion to every request: it
answers within 300 ms on pull request, push and release runs (100 ms nightly),
or within its dated exception in `tests/performance/budget.json`. A request
over its limit is measured once more, and the assertion fails only when both
readings are over; the failure names both (Ruben, 28 Dec 2026, the rule first
paint follows since 24 Dec, REQ-FPS-007). The budgets stay as they are and keep
failing the job.

The second reading resends the request as it was sent, so it is only taken
where resending changes no data: a GET, HEAD or OPTIONS, a PUT that succeeded
(HTTP PUT is idempotent, so the same PUT again stores the same state), or a
write the server refused with a 4xx other than 401 and 429. A POST, PATCH or
DELETE that changed data is not sent twice; it keeps its single reading, and
its assertion says `one reading`. The rule lives in
`hydra-gates/scripts/lib/check_perf_budget.py` in ConductionNL/.github.

A POST that changes no data (a validation, a preview, a draft that is not
kept) is listed under `changesNoData` in `tests/performance/budget.json`, with
the reason resending it changes nothing; it is measured again like a GET. The
list holds the health-ping, live-tile and iframe validations, the iframe
framing check, the visibility preview, the video URL parse, the export preview
and the status-report draft. The Confluence dry run is left out: it uploads a
file, which the resend would have to send again.

## launchpad-api-flows

Seeded success paths: each folder creates its own records, reads them back after
every write, asserts the refusals on those real records and deletes what it made,
so it reruns on the same instance. Same `00 setup` / `99 teardown` as the reach
collections; no demo data.

- `10 seeded: embed token and tenant theme`: a tenant theme (bad CSS value, custom
  CSS outside `:root` and an http logo are refused) and an embed token for a new
  dashboard. The JWT renders the embed data and page (`frame-ancestors` names the
  host origin) with the theme colour; no token is 401 `missing_token`, another
  dashboard 403 `scope_mismatch`, framing from another site 403 `origin_mismatch`.
  A theme change shows in the embed; deleting a theme in use is 409
  `theme_in_use` until `?force=true`, after which the embed falls back to no theme
  CSS. Revoke makes the JWT 401 `token_revoked`, unrevoke restores it, re-issue
  gives a new JWT and kills the old one. Embed tokens have no delete route, so the
  cleanup deletes them as OpenRegister objects (`/api/objects/launchpad/embed_token/{id}`).
- `11 seeded: kiosk playlist`: a playlist opens on its public token without
  signing in, one entry opens on its own, an edit shows on the screen, revoke
  kills the token (404); another user cannot see, edit or revoke it, nor build a
  playlist of the admin's dashboard.
- `12 seeded: per-user settings`: a preference, the analytics opt-out and the
  summary-mail frequency stay with the user who set them; an unusable key, a value
  over 8192 bytes and an unknown frequency are refused and leave the stored value.
- `13 seeded: scheduled export`: a weekly CSV export to Files is scheduled for
  Monday 08:00 Europe/Amsterdam, rescheduled to daily 06:30, previewed (not
  stored), run (the file lands in the owner's Files with the previewed checksum,
  the run is in the history and on the export) and deleted; another user gets 404
  for reading, changing, running or deleting it. The cleanup removes the delivered
  files over WebDAV.
- `14 seeded: app catalogue and requests`: a catalogue entry (ftp address, bad app
  id and non-admin refused) is shown to every user until it is limited to the admin
  group; a user's request for a missing app is approved into a new entry the user
  then sees, deciding it again is 409, a second request needs a reason to be
  declined. Both entries are removed; the decided requests stay (no delete route).

The first theme and the first token on a fresh instance are slow (OpenRegister's
first write to the embed schemas, the first signing key): dated exceptions in
`tests/performance/budget.json`.

## launchpad-api-weather-visibility

The weather provider admin setting (`GET`/`PUT /api/admin/weather-provider`)
and the visibility group picker (`GET /api/visibility/groups`), the last API
routes no CI-run collection called. The setting is read, a refused URL stores
nothing, a URL is set (trimmed) and read back, the API key is reported as
configured but never returned (skipped on an instance that already has a key,
which is never overwritten), non-admin 403 and anonymous 401 change nothing,
and the original URL is restored. The picker shows the admin every group sorted
by display name, a non-admin only their own group, and refuses anonymous callers.
Seeds its own user and group; teardown removes them and revokes the app passwords.

## launchpad-api-error-paths

`launchpad-api-error-paths.postman_collection.json` is generated by `cov/tools/newman-flows/gen_lp_errors.py` on the
`sig-pipeline/state` branch of OpenRegister. It uses the same setup as `launchpad-api-reach-read`, with its own
non-admin user and app passwords.

It covers colleague activity, people, the widget picker, iframe, live, health-ping and weather tiles. For each, it
sends input launchpad must refuse or flag, and asserts:

- the status;
- the JSON field that says why;
- that no entries or results come back;
- the same call as the non-admin;
- the same call made anonymously, which is refused.

Found while writing it (12 Dec 2026): `GET /api/colleague-activity?limit=abc` (or any `limit` outside 1..500)
answered Nextcloud's bare 500 page. The dispatcher range-checks every int parameter named `limit`. `limit` is now
taken as text: a non-number is a 400 `limit_not_a_number`, and a number is clamped by the service.

`lib/Middleware/ParameterRangeMiddleware.php` (12 Dec 2026) does the same for every other route. When the
dispatcher's range check throws `ParameterOutOfRangeException`, the middleware answers 400:

```json
{"error": "parameter_out_of_range", "parameter": "limit", "value": 1000, "min": 1, "max": 500}
```

Before, these requests got a 500 page. Affected routes include `work-packages`, `filter-event` reports,
scheduled-export runs and news items. The collection asserts it on `work-packages` with `limit=1000` and `limit=abc`.


## Group dashboard and translation depth

`launchpad-api-group-translations-depth.postman_collection.json` (65 requests) covers the group dashboard routes
(list, create, get, update, set default, delete) and the per-language dashboard translation routes: shape and
read-back, the one-default-per-group swap, a default that cannot point at another group's dashboard, the
only-dashboard-in-a-group rule, language conflicts, `copyFrom`, the primary and last-variant rules, and refusals for
a non-admin, a non-owner and anonymous callers. It keeps one standing "keeper" dashboard in each of two made-up groups
(`newman-depth-group`, `newman-other-group`) so the only-dashboard rule can be asserted on every run; everything else it
creates it deletes.

## Reactions while switched off

`launchpad-api-reactions-disabled-depth.postman_collection.json` (15 requests) covers the dashboard reaction routes in
their shipped state, reactions off: the empty read shape, refused writes whatever the body, idempotent delete, an empty
users page, unknown dashboard, and refusals for a user without access and anonymous callers. The happy path needs the
admin switch (`reactions_enabled_default`) which has no API route, so it belongs in a seeded run.
