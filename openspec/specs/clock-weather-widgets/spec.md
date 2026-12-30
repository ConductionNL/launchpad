# clock-weather-widgets Specification

## Purpose
TBD - created by archiving change clock-weather-widgets. Update Purpose after archive.

## Requirements

### Requirement: REQ-CLOCK-001 Register client-side clock widget

The system MUST register a `launchpad_clock` widget with the Nextcloud Dashboard Widget API (v2) that is rendered entirely client-side, with no backend endpoint and no data fetch on discovery.

#### Scenario: Clock widget appears in discovery
@e2e exclude never built: no `launchpad_clock` or `launchpad_weather` widget is registered with Nextcloud's dashboard (no widget provider class in lib/, no registerWidget call; `git log --all -Slaunchpad_clock -- src lib appinfo templates` returns nothing). LaunchPad's own Add Widget modal offers the types as `clock` and `weather` (src/constants/widgetRegistry.js), which is not the id this scenario names; the written-out test is kept as test.fixme in tests/e2e/clock-weather-widgets.spec.ts
- GIVEN the LaunchPad app is installed and enabled
- WHEN the user opens the "Add Widget" modal on a dashboard
- THEN the clock widget MUST appear in the widget list with id `launchpad_clock`
- AND the widget MUST have a title and an icon
- AND the widget MUST NOT fetch any data on discovery — it is fully client-side

#### Scenario: Clock widget registration via IManager
@e2e exclude a PHP boot-time call with no browser surface, and never built: lib/ holds no ClockWidgetProvider and no registerWidget call, `git log --all -SClockWidgetProvider -- src lib appinfo templates` returns nothing, and no unit test pins it
- GIVEN `OCP\Dashboard\IManager` is available
- WHEN the LaunchPad app boots
- THEN the app MUST register `ClockWidgetProvider` by calling `$manager->registerWidget(...)`

#### Scenario: No backend endpoint or migration
@e2e exclude asserts that source artefacts are absent across an app upgrade (no clock route, no migration); an upgrade and the migration list cannot be observed from Playwright. The client-side half is pinned by src/components/Widgets/Renderers/__tests__/ClockWidget.spec.js (renders without ever importing axios or calling a LaunchPad endpoint); nothing pins the absence of a migration
- GIVEN the clock widget is implemented
- WHEN the LaunchPad app is upgraded
- THEN NO custom API endpoint (e.g. `/api/clock/...`) MUST exist for the clock
- AND NO database migration MUST be created — the clock reads only the device clock and its `widgetContent` config

### Requirement: REQ-CLOCK-002 Configure clock style, format, and timezone

The system MUST store clock configuration in the placement `widgetContent` JSON so a dashboard author can choose analog or digital style, 12- or 24-hour format, a timezone, and a locale-aware date.

#### Scenario: Digital style configuration
@e2e exclude covered by src/components/Widgets/Renderers/__tests__/ClockWidgetForm.spec.js (vitest) 'assembles {style, hourFormat, timezone, showDate} for a digital clock': a digital form with `24h`, `Europe/Amsterdam` and the date on assembles exactly the persisted content named here; there is no browser surface beyond the form.
- GIVEN a clock widget is placed on a dashboard
- WHEN the author selects style = `digital`, hourFormat = `24h`, timezone = `Europe/Amsterdam`, showDate = true
- THEN the config MUST persist as `{ "style": "digital", "hourFormat": "24h", "timezone": "Europe/Amsterdam", "showDate": true }`

#### Scenario: Analog style configuration
@e2e exclude covered by src/components/Widgets/Renderers/__tests__/ClockWidgetForm.spec.js (vitest): 'assembles only {style, timezone} for an analog clock' asserts the persisted shape with no `hourFormat` or `showDate`, 'switching style to analog via updateField drops hourFormat/showDate from the emitted content' asserts the switch, and 'offers a non-empty list of IANA timezone identifiers' asserts the picker lists `Europe/Amsterdam`.
- GIVEN a clock widget is placed on a dashboard
- WHEN the author selects style = `analog` and timezone = `America/New_York`
- THEN the config MUST persist as `{ "style": "analog", "timezone": "America/New_York" }`
- AND the config UI MUST offer a timezone picker listing IANA timezone identifiers

#### Scenario: Defaults when unset
@e2e exclude covered in parts by vitest: src/components/Widgets/Renderers/__tests__/ClockWidget.spec.js 'defaults to style=digital, timezone follows device, showDate=true when content is empty' asserts the digital style and the date, and ClockWidget.timezone.spec.js 'shows the injected user timezone when the clock names none' asserts the Nextcloud timezone default. The `auto` hour format that follows the user locale is not pinned by a test yet.
- GIVEN a newly placed clock widget with no explicit config
- WHEN it first renders
- THEN it MUST default to style = `digital`, hourFormat following the user locale, timezone = the user's Nextcloud timezone, showDate = true

### Requirement: REQ-CLOCK-003 Render locale-aware clock, WCAG AA

The system MUST render the clock in the browser using the configured timezone and format, with a locale-aware date, accessible to screen readers.

#### Scenario: Digital time honours timezone and format
@e2e exclude covered by src/components/Widgets/Renderers/__tests__/ClockWidget.spec.js (vitest): 'renders digital time in the configured timezone and 24h format' (15:05:09 for Europe/Amsterdam), 'renders an AM/PM suffix for a 12h configuration', 'renders a different timezone correctly (America/New_York)' and 'updates the rendered time after one second elapses' (the per-second tick).
- GIVEN a clock with style = `digital`, hourFormat = `24h`, timezone = `Europe/Amsterdam`
- WHEN the widget renders
- THEN it MUST display the current time in that timezone in 24-hour form, updating at least once per second (or per minute if seconds are hidden)
- AND a `12h` configuration MUST render an AM/PM suffix instead

#### Scenario: Locale-aware date
@e2e exclude covered by src/components/Widgets/Renderers/__tests__/ClockWidget.spec.js (vitest) 'formats the date per the Dutch locale via Intl, not hardcoded English': on a Dutch locale the date contains `zaterdag` and `juni`.
- GIVEN a clock with showDate = true and the user's Nextcloud locale is Dutch
- WHEN the widget renders the date
- THEN the date MUST be formatted per the Dutch locale via `Intl` (e.g. weekday and month names in Dutch), not hardcoded English

#### Scenario: Analog clock is accessible
@e2e exclude covered by src/components/Widgets/Renderers/__tests__/ClockWidget.spec.js (vitest) 'analog clock exposes the current time as text via aria-label (WCAG AA)': the analog face has `role=img` and an `aria-label` that contains the time.
- GIVEN a clock with style = `analog`
- WHEN a screen reader accesses the widget
- THEN the widget MUST expose the current time as text (e.g. via `aria-label` or a visually-hidden element), so the time is not conveyed by the analog face alone

### Requirement: REQ-CLOCK-004 A digital clock can carry a caption and hide its seconds

A digital clock MUST draw `content.caption`, when it is not blank, as a line above the time inside the card, followed by
the timezone it shows (" · Europe/Amsterdam"), and MUST then read from the top left. With `content.showSeconds: false`
the time MUST show hours and minutes only. The clock form MUST offer both and MUST persist them only when they differ
from the default (no caption, seconds shown), so a plain digital clock keeps the REQ-CLOCK-002 shape.

#### Scenario: LpDemoKcc clock
@e2e exclude covered by src/components/Widgets/Renderers/__tests__/ClockWidget.caption.spec.js (vitest) 'draws the caption with the timezone and the time without seconds': the caption reads `Nu · Europe/Amsterdam` and the time `15:05`.
- GIVEN a digital clock with `{ hourFormat: "24h", timezone: "Europe/Amsterdam", caption: "Nu", showSeconds: false }`
- WHEN the widget renders
- THEN the card shows "Nu · Europe/Amsterdam" above the time as HH:MM and the date under it

#### Scenario: Plain digital clock
@e2e exclude covered by src/components/Widgets/Renderers/__tests__/ClockWidget.caption.spec.js (vitest): 'keeps a plain digital clock in its REQ-CLOCK-002 shape' asserts the persisted `{ style, hourFormat, timezone, showDate }` and 'keeps the seconds and draws no caption by default' asserts the seconds stay.
- GIVEN a digital clock without `caption` and `showSeconds`
- WHEN the author saves the form unchanged
- THEN the content MUST persist as `{ style, hourFormat, timezone, showDate }`
- AND the time MUST keep its seconds

### Requirement: REQ-WEATHER-001 Register weather widget with server-side fetch

The system MUST register a `launchpad_weather` widget (v2) whose reading is fetched server-side, so any provider API key stays on the server and the browser calls only a LaunchPad endpoint.

#### Scenario: Weather widget appears in discovery
@e2e exclude never built: no `launchpad_clock` or `launchpad_weather` widget is registered with Nextcloud's dashboard (no widget provider class in lib/, no registerWidget call; `git log --all -Slaunchpad_clock -- src lib appinfo templates` returns nothing). LaunchPad's own Add Widget modal offers the types as `clock` and `weather` (src/constants/widgetRegistry.js), which is not the id this scenario names; the written-out test is kept as test.fixme in tests/e2e/clock-weather-widgets.spec.ts
- GIVEN the LaunchPad app is installed and enabled
- WHEN the user opens the "Add Widget" modal on a dashboard
- THEN the weather widget MUST appear in the widget list with id `launchpad_weather`
- AND the widget MUST have a title and an icon

#### Scenario: Weather widget registration via IManager
@e2e exclude a PHP boot-time call with no browser surface, and never built: lib/ holds no WeatherWidgetProvider and no registerWidget call, `git log --all -SWeatherWidgetProvider -- src lib appinfo templates` returns nothing, and no unit test pins it
- GIVEN `OCP\Dashboard\IManager` is available
- WHEN the LaunchPad app boots
- THEN the app MUST register `WeatherWidgetProvider` by calling `$manager->registerWidget(...)`

#### Scenario: Browser fetches via the placement endpoint, key never exposed
@e2e exclude covered by PHPUnit: tests/Unit/Controller/WeatherControllerTest.php::testAuthorizedCallerGetsReadingWithoutCredentials asserts the 200 answer carries the reading and no `apiKey`, no `providerUrl` and no URL at all, and tests/Unit/Service/WeatherServiceTest.php::testResponseNeverContainsApiKeyOrProviderUrl asserts the service result never holds the configured key or provider host. The exact key set of the answer is not asserted.
- GIVEN a weather placement the current user may view
- WHEN the widget calls `GET /api/weather/{placementId}`
- THEN the response MUST be `{ location, tempValue, units, condition, conditionText, language, fetchedAt, stale }`
- AND the response MUST NOT contain the provider API key or the raw provider URL

#### Scenario: Caller authorization
@e2e exclude covered by tests/Unit/Controller/WeatherControllerTest.php::testUnauthorizedPlacementGets403AndNoFetch (PHPUnit): a user who may not view the placement gets 403 and `resolveForPlacement` is never called, so nothing is fetched.
- GIVEN a weather placement on a dashboard the current user may NOT view
- WHEN the user calls `GET /api/weather/{placementId}`
- THEN the system MUST return 403 and MUST NOT perform the fetch

### Requirement: REQ-WEATHER-002 Resolve provider, fetch, and cache

The system MUST resolve the weather reading via the Nextcloud `weather_status` provider when available, otherwise via a configurable provider URL with a server-held API key, fetching via `OCP\Http\Client` and caching in `ICache`.

#### Scenario: Reuse weather_status when present
@e2e exclude the weather_status path fetches from met.no, an external service the CI fixture cannot reach, and its provider URL is not configurable; pinned by tests/Unit/Service/WeatherServiceBranchesTest.php (testWeatherStatusMetricReadingUsesNextHourSymbolAndAddress, testWeatherStatusImperialReadingFallsBackToSixHourSymbolAndDefaultLabel, testWeatherStatusDisabledGivesUnavailable)
- GIVEN the Nextcloud `weather_status` provider is available on the instance
- WHEN `WeatherService` resolves a placement's location
- THEN it MUST obtain the reading through the `weather_status` provider pattern rather than a bespoke external call

#### Scenario: Fallback to configurable provider URL
- GIVEN `weather_status` is NOT available
- WHEN `WeatherService` resolves a placement's location
- THEN it MUST fetch from the admin-configured provider URL using `OCP\Http\Client`, sending the admin-held API key server-side only

#### Scenario: Cached within TTL
@e2e exclude covered by tests/Unit/Service/WeatherServiceTest.php::testCacheHitWithinTtlServesWithoutUpstreamCall (PHPUnit): with a 900-second TTL and a reading fetched just now, the service returns it with `stale = false` and never asks the HTTP client service for a client. The test uses a fresh reading, not one 200 seconds old.
- GIVEN a weather reading fetched 200 seconds ago with a 900-second TTL
- WHEN the endpoint is called again for the same location + units + language
- THEN the system MUST return the cached reading with `stale = false` and MUST NOT perform a new upstream fetch

#### Scenario: Upstream failure degrades gracefully
@e2e exclude covered by tests/Unit/Service/WeatherServiceTest.php (PHPUnit): testStaleFallbackWhenUpstreamFails asserts the last-known reading comes back with `stale = true`, and testNoCacheAndUpstreamFailureReturnsErrorShape asserts the `weather_unavailable` error shape when nothing is cached. tests/Unit/Controller/WeatherControllerTest.php::testNoReadingAnswersTheErrorShapeWith200 asserts the route answers that shape with 200. The widget's error state is pinned by WeatherWidget.spec.js.
- GIVEN the weather provider is unreachable or returns a non-2xx status
- WHEN resolution fails and a previously cached reading exists
- THEN the endpoint MUST return the last-known reading with `stale = true`
- AND WHEN no cached reading exists THEN it MUST return an error shape and the widget MUST render an error state, never crash

#### Scenario: A placement location works without an admin provider
@e2e exclude the reading comes from Nominatim and met.no, external services the CI fixture cannot reach; pinned by tests/Unit/Service/WeatherPlaceLocationTest.php and tests/Unit/Service/MetNoPlaceForecastTest.php
- GIVEN a weather placement with location `Amsterdam`, no admin-configured provider URL, and a viewer without a location in `weather_status`
- WHEN `WeatherService` resolves the placement
- THEN it MUST geocode the location through OpenStreetMap Nominatim and fetch the met.no forecast for it, the same free sources `weather_status` uses, caching the coordinates
- AND the reading MUST be labelled with the location as the author wrote it
- AND an admin-configured provider URL, when set, MUST still be used instead for a placement location

#### Scenario: The viewer's own weather status location wins
@e2e exclude the weather_status path fetches from met.no, which the CI fixture cannot reach; pinned by tests/Unit/Service/WeatherPlaceLocationTest.php (testViewerStatusLocationWinsOverPlacementLocation, testViewersWithOwnLocationsNeverShareACachedReading)
- GIVEN a weather placement with a location and a viewer who set a location in `weather_status`
- WHEN `WeatherService` resolves the placement for that viewer
- THEN it MUST read the viewer's `weather_status` location, not the placement location
- AND the cached reading MUST be keyed on the viewer's coordinates, so two viewers with their own locations never share a reading

#### Scenario: The empty and error states fit a 2x2 card
@e2e exclude the states need a placement answering `{configured: false}` or failing, which the CI fixture's weather source does not give on demand; pinned by src/components/Widgets/Renderers/__tests__/WeatherWidget.spec.js (compact states fit a 2x2 card) and the style golden in placementReading.golden.json
- GIVEN a weather card of 2x2 grid cells that is not set up or whose reading failed
- WHEN the widget renders
- THEN it MUST show one short line (two lines at most, the full hint kept for assistive technology) and one action, with nothing clipped
- AND without a placement location the action MUST be "Set location", leading to the viewer's weather status on the Nextcloud dashboard

#### Scenario: No weather source is not an upstream failure
- GIVEN a weather placement without a location while the viewer has no location in `weather_status`
- WHEN the widget calls `GET /api/weather/{placementId}` and no fresh cached reading exists
- THEN the endpoint MUST answer 200 with `{ configured: false }` and MUST NOT perform a fetch
- AND the widget MUST render its empty state saying what to set up, not the error state, so the browser console shows no failed request

### Requirement: REQ-WEATHER-003 Locale-aware units and language, WCAG AA

The system MUST derive units and forecast language from the requesting user's Nextcloud locale (with an author override for units), and MUST render the condition accessibly. This guards against the historical Nextcloud weather bug of hardcoded units and English-only strings.

#### Scenario: Units follow the user locale
- GIVEN a user whose Nextcloud locale implies metric units
- WHEN the weather reading is resolved with units-follow-locale enabled
- THEN `units` MUST be metric (°C, km/h) and the response MUST state `units`
- AND a user whose locale implies imperial units MUST receive °F / mph without any code change

#### Scenario: Author override of units
@e2e exclude covered by tests/Unit/Service/WeatherServiceTest.php::testAuthorUnitsOverrideWinsOverLocale (PHPUnit): an `imperial` override on the placement beats an `nl_NL` viewer, and the result says `imperial`.
- GIVEN an author has overridden units to `imperial` for a specific weather tile
- WHEN the reading is resolved
- THEN the response `units` MUST be `imperial` regardless of the viewer's locale

#### Scenario: Forecast language follows the locale
- GIVEN the user's Nextcloud language is Dutch
- WHEN the weather reading is resolved
- THEN `conditionText` MUST be requested/rendered in Dutch where the provider supports it, and `language` MUST report `nl`
- AND English MUST be the fallback when the provider has no localisation, never a silent wrong-language string

#### Scenario: Condition is not conveyed by icon or colour alone
- GIVEN a weather tile rendering a condition (e.g. "Light rain")
- WHEN a screen-reader or colour-blind user views it
- THEN the condition MUST be conveyed by an icon AND a text label
- AND the temperature MUST carry an accessible label including its units

### Requirement: A weather placement can draw its reading as one row
A weather placement with `content.layout: "row"` MUST draw the condition icon at the start of the card and, beside it, the place above the temperature and the condition on one line. Without the option the reading MUST keep the centred column.

#### Scenario: Weather on the Today page
- GIVEN the weather placement on Today has `layout: "row"`
- WHEN the reading for Zuiddrecht is -1 °C, clear
- THEN the sun icon stands at the start of the card
- AND "Zuiddrecht" stands above "-1 °C" with "Clear" on the same line

#### Scenario: Default
- GIVEN a weather placement without `layout`
- THEN the reading is the centred column
