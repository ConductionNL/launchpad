# platform-baseline Specification

## Purpose
What LaunchPad takes from the Nextcloud it runs on instead of building itself: sign-in, hosting, the organisation's theme, the language, group membership, installing as a phone app and light or dark mode. Each requirement names what LaunchPad must do so that the platform behaviour reaches every LaunchPad page.

## Requirements

### Requirement: LaunchPad has no login of its own (REQ-PLB-001)

LaunchPad MUST run in the Nextcloud session and MUST NOT offer a login form, password store or token flow of its own. Every LaunchPad page and API route MUST require a signed-in Nextcloud user, except the routes that exist to serve visitors without an account: a public dashboard share (`PageController::publicShare`, `PublicShareController::show` and `::unlock`), the public start page (`PageController::start`), a kiosk link (`KioskController::render` and `::renderEntry`), the live widgets of a public link or kiosk screen (`PublicWidgetController::share` and `::kiosk`), an embedded widget or dashboard (`EmbedController::render` and `::data`, `EmbedSdkController::bundle`), the OpenAPI document (`OpenApiController::show`) and the health check (`HealthController::index`). Single sign-on therefore comes from whatever Nextcloud is set up with (user_oidc, user_saml or LDAP), without a LaunchPad setting.

#### Scenario: Signed in once, no second prompt

- **GIVEN** Pieter signed in to Nextcloud through the organisation's identity provider
- **WHEN** he opens `/apps/launchpad/`
- **THEN** his start page loads without a LaunchPad sign-in step

@e2e exclude covered by SignedInOnceTest::testTheWorkspaceNeedsOnlyTheNextcloudSession and ::testTheAppRootIsTheWorkspaceAction (phpunit; the root is page#index, which needs only the Nextcloud session: no admin, password confirmation or strict cookie of its own) and PageControllerIndexTest::testASignedInUserGetsTheirWorkspace (phpunit)

#### Scenario: Signed-out visitor goes to the Nextcloud login

- **GIVEN** a browser without a Nextcloud session
- **WHEN** it opens `/apps/launchpad/`
- **THEN** Nextcloud answers with its own login page (and from there the identity provider)
- **AND** no LaunchPad page or dashboard data is sent before sign-in

@e2e exclude covered by tests/Unit/Controller/SignedOutVisitorGoesToLoginTest.php (/ is page#index; page#index, page#deepLink and dashboardApi#list carry no PublicPage, so Nextcloud's middleware sends a session-less browser to its login before LaunchPad runs) (phpunit)

#### Scenario: Only the visitor routes are public

- **GIVEN** the LaunchPad controllers
- **WHEN** their routes are listed with their auth attributes
- **THEN** only the public share, start page, kiosk, public live widget, embed, OpenAPI document and health routes carry `#[PublicPage]` or `@PublicPage`

@e2e exclude covered by OnlyVisitorRoutesArePublicTest::testOnlyTheVisitorRoutesArePublic and ::testEveryPublicMethodIsARoute (phpunit; walks every controller in lib/Controller and pins the full list of public methods)

### Requirement: LaunchPad runs on the organisation's own servers (REQ-PLB-002)

LaunchPad MUST install as an ordinary Nextcloud app on the organisation's own instance and MUST keep its dashboards, placements, rules and settings in that instance's database and app config. It MUST NOT depend on a hosted Conduction service. A server-side outbound request MUST go only to an address an administrator configured (weather provider, feeds, health pings) or an author placed on a dashboard (live tile, embed, news feed).

#### Scenario: Installed from the app store on an own instance

- **GIVEN** a Nextcloud instance run by the organisation
- **WHEN** an administrator enables LaunchPad
- **THEN** every dashboard is stored in that instance's database
- **AND** LaunchPad works with no account at, or connection to, any outside service

#### Scenario: No outbound call without a configured address

- **GIVEN** a fresh install with no weather provider, feed, live tile or embed configured
- **WHEN** users open their dashboards
- **THEN** the LaunchPad server makes no outbound HTTP request

### Requirement: Every page takes on the organisation's theme (REQ-PLB-003)

LaunchPad styles MUST take colours, fonts and corner radii from Nextcloud's theme variables (`--color-*`, `--border-radius*`, `--font-face`), so a Nextcloud theme or a thematiq NL Design System theme restyles every LaunchPad page without a LaunchPad setting. A hard-coded colour MAY only appear as a user-chosen value (a tile or widget colour) or as a fallback behind a theme variable.

#### Scenario: A government theme restyles the start page

- **GIVEN** thematiq applies the organisation's NL Design System theme
- **WHEN** Pieter opens his start page
- **THEN** the page chrome, buttons and links show the theme's colours and font

#### Scenario: Per-dashboard looks are separate

- **GIVEN** the organisation theme and a dashboard with its own look (change `platform-dashboard-theme-and-css`)
- **WHEN** the dashboard renders
- **THEN** the organisation theme still sets every value the dashboard look leaves open

@e2e exclude covered by src/utils/__tests__/dashboardLook.spec.js 'leaves every value a look does not set to the organisation theme' and 'draws a look as scoped variables, and nothing for a dashboard that follows the theme' (vitest) and src/views/__tests__/Views.look.spec.js "draws the active dashboard's look, and nothing for one that follows the theme" (vitest; the look is scoped to the dashboard element)

### Requirement: Every string is translatable and follows the user's language (REQ-PLB-004)

Every user-facing string in LaunchPad MUST go through the Nextcloud l10n domain `launchpad` (`t('launchpad', ...)` in the frontend, `IL10N` for the app id in PHP). LaunchPad MUST ship Dutch and English translations, and pages MUST show the language chosen in the user's Nextcloud personal settings.

#### Scenario: Dutch user

- **GIVEN** Pieter set his Nextcloud language to Nederlands
- **WHEN** he opens LaunchPad
- **THEN** the menus, buttons and empty states are in Dutch

@e2e exclude covered by src/__tests__/translationDomainDutch.spec.js (vitest; the shipped l10n/nl.js registered as the page registers it: the widget menu entry 'Wie ziet deze widget?', the button 'Opnieuw controleren' and the empty tabs widget 'Nog geen tabbladen. ...' render in Dutch) and tests/l10n/check-l10n-parity.js (npm run check:l10n-parity; nl carries every key of en)

#### Scenario: No string in another app's domain

- **GIVEN** the frontend sources
- **WHEN** every `t(` and `n(` call is listed
- **THEN** each one names the domain `launchpad`

@e2e exclude a source scan, not a browser behaviour: scripts/lint-translation-domain.js fails npm run lint (run in CI) on any t()/n() call in src/ whose domain is not 'launchpad'; it passes on this tree

### Requirement: Group dashboards follow the groups set at sign-in (REQ-PLB-005)

LaunchPad MUST read a user's groups from Nextcloud (`IGroupManager`) at the moment it resolves a dashboard or a visibility rule, and MUST NOT keep its own copy of group membership. Groups an identity provider sends at sign-in (through user_oidc or user_saml group provisioning) therefore decide the group dashboards and group rules from that request on. Routing to a group dashboard follows the resolver in `admin-templates` (REQ-TMPL-013).

#### Scenario: New group at sign-in

- **GIVEN** the identity provider adds Pieter to group "KCC" and Nextcloud provisions it at sign-in
- **AND** a group dashboard is shared with "KCC"
- **WHEN** Pieter opens LaunchPad after that sign-in
- **THEN** the "KCC" dashboard is available to him without an administrator action in LaunchPad
@e2e exclude covered by DashboardServiceLifecycleTest::testGroupAccessFollowsAMembershipThatChanges and RuleEvaluatorServiceTest::testAGroupRuleFollowsTheMembershipAtEveryEvaluation (phpunit): the groups are read at every call, so a group added at sign-in opens the group dashboard and its rules at once

#### Scenario: Group removed

- **GIVEN** the identity provider no longer sends "KCC" for Pieter
- **WHEN** he signs in again and opens LaunchPad
- **THEN** the "KCC" dashboard and widgets with a "KCC" visibility rule are no longer shown to him
@e2e exclude covered by DashboardServiceLifecycleTest::testGroupAccessFollowsAMembershipThatChanges and RuleEvaluatorServiceTest::testAGroupRuleFollowsTheMembershipAtEveryEvaluation (phpunit): a group the identity provider stops sending no longer opens the dashboard or matches a rule

### Requirement: Pages install on a phone through Nextcloud's web app manifest (REQ-PLB-006)

LaunchPad pages MUST be installable from the browser's "add to home screen" option through the web app manifest Nextcloud serves, and LaunchPad MUST NOT ship a manifest or service worker of its own. The installed app opens where Nextcloud's default app points; with LaunchPad set as default app, that is the LaunchPad start page. The page layout on a phone follows board LpMobile.

#### Scenario: Add to home screen

- **GIVEN** LaunchPad is the Nextcloud default app
- **WHEN** Pieter chooses "Add to home screen" on a LaunchPad page in his phone's browser
- **THEN** a home screen icon appears
- **AND** opening it shows his LaunchPad start page in a window without the browser bar

@e2e exclude a phone browser's own "Add to home screen" action, the home screen icon and the window without the browser bar are browser and operating system chrome that Playwright cannot drive; what LaunchPad does on its side is pinned by src/utils/__tests__/installPrompt.spec.js ('hides once the page runs as an installed app' and 'reads the standalone display mode', vitest), and the web app manifest is Nextcloud's own, as the requirement says.

### Requirement: Pages follow light or dark mode (REQ-PLB-007)

LaunchPad pages MUST use Nextcloud's theme variables for every surface, text and border colour, so they follow the user's Nextcloud theme setting, including "follow the system" light or dark, without a LaunchPad setting.

#### Scenario: Device in dark mode

- **GIVEN** Pieter's Nextcloud theme follows the system and his device is in dark mode
- **WHEN** he opens his start page
- **THEN** the page, widget frames and menus show the dark theme
- **AND** text keeps WCAG AA contrast against its background

### Requirement: Outbound requests use the server's proxy setting (REQ-PLB-008)

Every server-side request LaunchPad sends to another site, for news feeds, calendar feeds, live tiles, weather, health pings and embed checks, MUST go through Nextcloud's HTTP client (`IClientService`), so the proxy an administrator set in `config.php` (`proxy`, `proxyuserpwd`, `noproxy`) applies without a LaunchPad setting. LaunchPad MUST NOT open its own connections with `curl_*`, `file_get_contents` on a URL, or a client it builds itself. The one exception is the SFTP delivery channel of scheduled exports (`SftpUploader`), because `IClientService` cannot carry SFTP: it uses libcurl and MUST take the same three settings itself, tunnelling through `proxy` with CONNECT, sending `proxyuserpwd` and reaching the hosts on `noproxy` directly.

#### Scenario: A live tile behind the organisation's proxy

@e2e exclude the proxy and no-proxy lists are applied by Nextcloud's own HTTP client from config.php, which an e2e run cannot change; what LaunchPad owes, that every outbound request goes through that client and none through its own curl or URL read, is asserted by NoConnectionOfItsOwnTest::testOnlyTheSftpChannelCallsCurl and ::testNoOwnClientAndNoUrlRead (the SFTP channel takes the same settings itself, SftpUploaderTest).

- **GIVEN** the Nextcloud server has `proxy` set to `http://proxy.gemeente.local:3128`
- **AND** Ella placed a live tile that reads `https://data.gemeente.nl/api/meldingen`
- **WHEN** Pieter opens the dashboard and the tile fetches its value
- **THEN** the request leaves the server through `proxy.gemeente.local:3128`

#### Scenario: A host on the no-proxy list

@e2e exclude the proxy and no-proxy lists are applied by Nextcloud's own HTTP client from config.php, which an e2e run cannot change; what LaunchPad owes, that every outbound request goes through that client and none through its own curl or URL read, is asserted by NoConnectionOfItsOwnTest::testOnlyTheSftpChannelCallsCurl and ::testNoOwnClientAndNoUrlRead (the SFTP channel takes the same settings itself, SftpUploaderTest).

- **GIVEN** `noproxy` lists `intranet.gemeente.local`
- **WHEN** a news widget reads a feed from `https://intranet.gemeente.local/nieuws.rss`
- **THEN** the request goes to the intranet directly, not through the proxy

#### Scenario: No connection of its own

- **GIVEN** the LaunchPad `lib/` tree
- **WHEN** it is searched for `curl_`, `file_get_contents(` on a URL and `new Client(`
- **THEN** there are no matches outside the SFTP channel

@e2e exclude covered by NoConnectionOfItsOwnTest::testOnlyTheSftpChannelCallsCurl and ::testNoOwnClientAndNoUrlRead (phpunit; scans every PHP file under lib/ with comments stripped)

#### Scenario: An SFTP export behind the organisation's proxy

- **GIVEN** the Nextcloud server has `proxy` set to `proxy.gemeente.local:3128`, `proxyuserpwd` set and `noproxy` listing `intranet.gemeente.local`
- **WHEN** a scheduled export is delivered over SFTP
- **THEN** the transfer is tunnelled through `proxy.gemeente.local:3128` with those credentials, and `intranet.gemeente.local` is reached directly
- **AND** without a `proxy` the transfer goes direct

@e2e exclude covered by SftpUploaderTest::testTheTransferGoesThroughTheServersProxy, ::testAProxyWithoutCredentialsSendsNone and ::testNoProxyConfiguredMeansADirectTransfer (phpunit; asserts the curl options both transfers use)

### Requirement: A phone offers to put LaunchPad on the home screen (REQ-PLB-009)

On a screen narrower than 768 px, in a browser tab (not already opened as an installed app), the workspace SHALL show a
banner above the first widget: "Put LaunchPad on your home screen" with "Then your workplace opens with one tap, like
an app", and the buttons "Not now" and "Install" (nl "Zet Launchpad op uw beginscherm", "Niet nu", "Installeren").
On a phone-width screen with a title widget (REQ-TTL-002) the banner SHALL sit under the title widget, above the other
widgets (board LpMobile).
Where the browser offers an install prompt, Install SHALL open it; where it does not (Safari on iOS), Install SHALL
show the steps for the browser's Share, Add to Home Screen. "Not now" SHALL hide the banner on that device for 30 days.
The banner SHALL NOT show once the page runs as an installed app, on a wider screen, in the kiosk view or on a public
page. It SHALL be reachable by keyboard and screen reader like any notice.

#### Scenario: Pieter installs from the banner

- **GIVEN** Pieter opens his workplace in Chrome on a phone, not installed
- **WHEN** he chooses Install
- **THEN** the browser's install prompt opens
- **AND** after installing, opening LaunchPad from the home screen shows no banner

@e2e exclude covered by src/components/Workspace/__tests__/InstallBanner.spec.js 'Install opens the browser prompt and hides once accepted' and 'does not show when opened as an installed app' (vitest)

#### Scenario: Not now

- **GIVEN** the banner shows on Pieter's phone
- **WHEN** he chooses Not now
- **THEN** the banner does not show on that phone for 30 days

#### Scenario: A desktop screen

- **GIVEN** Pieter opens his workplace on a 1440 px screen
- **THEN** no install banner shows
