# Tasks: deep-link-address-in-first-load

- [x] 1.1 `PageController::resolveDeepLink` resolves `dashboards/<id or uuid>` through the visible dashboards before the slug-chain resolver (`VisibleDashboards::addressed`)
- [x] 1.2 Tests (`tests/Unit/Controller/PageControllerHelpersTest.php`, `tests/Unit/Controller/VisibleDashboardsTest.php`)
- [x] 2.1 Live: a board opened by `/dashboards/<uuid>` before/after on the sandbox reference stack (PR body)
