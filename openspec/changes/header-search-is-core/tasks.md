# Tasks: header-search-is-core

## 1. Stop replacing the field (REQ-SRCH-014)

- [x] 1.1 Remove `mountHeaderSearch(initialState.searchShortcuts)` and its import from `src/main.js`
- [x] 1.2 Delete `src/utils/headerSearchMount.js`, `src/utils/headerSearchField.js`, `src/components/HeaderSearchDropdown.vue` (with its unscoped style) and `src/services/headerSearch.js`, and their unit tests (`src/utils/__tests__/headerSearchField.spec.js`, `src/components/__tests__/HeaderSearchDropdown.spec.js`, `src/services/__tests__/headerSearch.spec.js`)
- [x] 1.3 Update `src/constants/__tests__/fixtures/propDefinitions.golden.json` for the removed component
- [x] 1.4 Keep the `searchShortcuts` initial state (`InitialStateBuilder`, `PageController`): the search widget reads it
- [x] 1.5 Remove the strings only the list used from `l10n/` (every shipped locale)
- [x] 1.6 Unit test `src/__tests__/noHeaderSearchOverride.spec.js`: no header-search mount in `src/main.js`, no selector on `.unified-search-input__button` or `.unified-search-menu` in `src/**/*.vue` and `src/styles/*.css`

## 2. Search through Nextcloud's dialog (REQ-SRCH-015)

- [x] 2.1 Confirm the provider's dashboard detail line (`LaunchPadSearchProvider`, `links->subline->forDashboard`) is what the dialog shows; no backend change expected (confirmed in code: `dashboardEntry()` puts `forDashboard()` in the `SearchResultEntry` subline the dialog renders; pinned by `tests/Unit/Search/DashboardSublineTest.php`, and `tests/e2e/header-search-is-core.spec.ts` compares the dialog's line with the provider's answer)
- [x] 2.2 Confirm a widget result deep-links to its placement from another app's page (REQ-SRCH-011) (confirmed in code: the provider builds the resource URL with `linkToRouteAbsolute` (`LaunchPadSearchProvider`), so it opens the same placement from any page; no change)

## 3. e2e

- [x] 3.1 Delete `tests/e2e/header-search-dropdown.spec.ts`
- [x] 3.2 New `tests/e2e/header-search-is-core.spec.ts`, citing `nc-unified-search-integration::the-same-field-on-launchpad-and-on-deck`, `::typing-opens-nextclouds-search-dialog-on-launchpad`, `::a-dashboard-found-from-deck` and `::the-same-results-on-launchpad`: compare the search field's box, icon and label (computed styles) on /apps/launchpad/start and /apps/deck/upcoming, assert no `.lp-header-search-field`, type "team" on both pages and read the Dashboards group in Nextcloud's dialog, open "Permits team" from Deck
- [ ] 3.3 Check that thematiq's same-shell-every-page e2e (search field box, icon and label on /apps/launchpad/start and /apps/deck) passes against this branch, and record the run in the PR

## 4. Follow-ups (not in this change)

- [ ] 4.1 Design agent: redraw board LpWerkplek without the results list under the top bar's field
- [ ] 4.2 If Ruben wants the list under the field back: a thematiq change (workplace layout, a real input in the workplace field for every page, fed by the unified search API) and a LaunchPad change that only contributes its provider and shortcut tip through that API
