# Proposal: admin-page-carries-its-first-reads

## Why

The admin settings page (`/settings/admin/launchpad`) missed the ADR-124 page budget: in the cloud run of 12 Dec 2026
(48988603987) it was usable at 1127 ms against a 905 ms Nextcloud floor, 222 ms over where a page may add 150 ms. Its
slowest requests were the five reads it sends as it mounts (the settings, the default group's dashboards, the setup
wizard's state and the admin tour's two preferences), each 317 to 355 ms on the runner. Every Nextcloud request costs
that much there, so any read after mount spends more than the whole allowance.

## What changes

- The page answers those reads, and the two the General tab adds (the footer settings, and where the former
  organisation menu went, a 410 the page reads), while it renders, through the same controller actions, and carries the answers in its
  initial state (`adminApiReads`, `[{path, params, data}]`, ADR-004: `IInitialState` and `loadState`).
- The settings bundle answers the first matching GET of each from the page, once, with the client the workspace already
  uses for its carried reads (`carriedApiReads.js`); a later GET asks the server as before.
- Access stays the endpoints' own: the settings, the wizard state and the footer settings are carried only for a viewer who holds the
  Launchpad admin setting (the route's `#[AuthorizedAdminSetting(LaunchPadAdmin::class)]`), and every check inside an
  action still runs. A read refused or failed is left out, so the browser asks and meets the same answer.

## Impact

`lib/Settings/AdminApiReads.php` (new), `lib/Controller/CarriedApiRead.php` (new, the read helper
`WorkspaceApiReads` used privately), `lib/Settings/AdminFormState.php`, `lib/Service/AdminPageStateBuilder.php`,
`src/settings.js`, `src/utils/carriedApiReads.js`, `src/utils/loadInitialState.js`.
