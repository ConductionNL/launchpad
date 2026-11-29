# iframe-embed-widget Specification

## Purpose
Show a page from another system, such as a business-intelligence report, as a live tile on a dashboard. Only hosts an administrator put on the allow-list can be embedded, the frame is always sandboxed, and a page that refuses framing gets a clear fallback with a link to open it in a new tab.
## Requirements
### Requirement: REQ-IFRAME-001 Register iframe-embed widget

The system MUST register a `launchpad_iframe` widget with the Nextcloud Dashboard Widget API (v2) so it appears in the widget picker.

#### Scenario: Widget appears in discovery
@e2e exclude never built: there is no `launchpad_iframe` id, no `IframeWidgetProvider` and no `supportsV2` declaration (`git log --all --oneline -SIframeWidgetProvider -- src lib appinfo` and `-Slaunchpad_iframe` return nothing; the archived change's tasks.md records the IManager registration as deferred). The widget ships as the LaunchPad-only type `iframe` ("Embedded page") in src/constants/widgetRegistry.js, and the picker path is driven by tests/e2e/iframe-embed-widget.spec.ts under config-stored-in-widgetcontent.
- GIVEN the LaunchPad app is installed and enabled
- WHEN the user opens the "Add Widget" modal on a dashboard
- THEN the iframe-embed widget MUST appear in the widget list with id `launchpad_iframe`
- AND the widget MUST have a title and an icon
- AND the widget MUST declare `supportsV2 = true`

#### Scenario: Registration via IManager
@e2e exclude never built, and PHP-internal: no `IframeWidgetProvider` exists and lib/AppInfo/Application.php makes no `registerWidget(...)` call (`git log --all --oneline -SIframeWidgetProvider -- src lib appinfo` returns nothing); no unit test pins it because there is nothing to pin.
- GIVEN `OCP\Dashboard\IManager` is available
- WHEN the LaunchPad app boots
- THEN the app MUST register `IframeWidgetProvider` by calling `$manager->registerWidget(...)`

#### Scenario: Config stored in widgetContent
- GIVEN an iframe widget is placed on a dashboard
- WHEN the author saves its configuration
- THEN the config MUST persist in the placement `widgetContent` JSON as `{ "url": "https://…", "title": "…", "height": 400, "aspect": "16:9", "sandbox": ["allow-scripts","allow-same-origin"], "allowListChecked": true }`
- AND NO database migration or schema change MUST be required

#### Scenario: A Power BI report as a live tile
- GIVEN an administrator added `app.powerbi.com` to the embed allow-list (REQ-IFRAME-002)
- AND an author places the iframe-embed widget on dashboard "Management" with the report's embed URL on `https://app.powerbi.com/` and title "Rapport Sociaal domein"
- WHEN a manager signed in to Power BI opens the dashboard
- THEN the report MUST render inside the sandboxed frame, titled "Rapport Sociaal domein" (REQ-IFRAME-004)
- AND `https://app.powerbi.com` MUST be in the page's `frame-src` (REQ-IFRAME-003)
- AND when Power BI refuses framing, the tile MUST show the fallback with "Open in new tab" instead of an empty frame

### Requirement: REQ-IFRAME-002 Admin allow-list of embeddable hosts, fail-closed

The system MUST restrict embeddable targets according to the allowed websites and their mode (REQ-ASET-021): in Only
this list mode to the hosts listed with purpose Embed, fail-closed; in Allow none mode to nothing; in Allow all mode
to every `https` host. The framability probe the server runs before saving MUST pass the egress guard of
REQ-ASET-022 in every mode. A refusal MUST name the reason of REQ-ASET-023.

#### Scenario: Allow-list default is empty and denies all
- GIVEN the mode is Only this list and no host is listed
- WHEN an author tries to save an iframe widget with any URL
- THEN the save MUST be rejected with reason `blocked-list`
- AND an empty list MUST be interpreted as "embed nothing" (deny all), never "allow all"

#### Scenario: Allowed host saves
- GIVEN the mode is Only this list and `status.example.com` is listed with purpose Embed
- WHEN an author saves an iframe widget with URL `https://status.example.com/board`
- THEN the save MUST succeed and `allowListChecked` MUST be `true`

#### Scenario: Disallowed host rejected at save
- GIVEN the mode is Only this list and only `status.example.com` is listed
- WHEN an author tries to save an iframe widget with URL `https://evil.example.net/`
- THEN the save MUST be rejected with reason `blocked-list` naming the host
- AND the placement MUST NOT be created or updated

#### Scenario: Allow all saves any https host
- GIVEN the mode is Allow all
- WHEN an author saves an iframe widget with URL `https://status.example.net/board`
- THEN the save MUST succeed
- AND the probe of that URL MUST have passed the egress guard

#### Scenario: Host removed after configuration is refused at render
- GIVEN an existing iframe placement whose host was later removed from the list, or whose mode became Allow none
- WHEN the dashboard is rendered
- THEN the frame MUST NOT be embedded
- AND the widget MUST render the REQ-ASET-023 sentence for its reason, never a live frame

### Requirement: REQ-IFRAME-003 Contribute allow-listed hosts to the frame-src CSP

The system MUST make the app's Content-Security-Policy `frame-src` follow the mode of REQ-ASET-021 on Launchpad pages:
in Only this list mode every host listed with purpose Embed as `https://<host>`; in Allow all mode the scheme source
`https:`; in Allow none mode nothing.

#### Scenario: Allow-listed host is added to frame-src
- GIVEN the mode is Only this list and `status.example.com` is listed with purpose Embed
- WHEN LaunchPad handles the `AddContentSecurityPolicyEvent`
- THEN the app `IContentSecurityPolicy` MUST include `https://status.example.com` in its `frame-src` directive

#### Scenario: Allow all opens frame-src to https
- GIVEN the mode is Allow all
- WHEN the CSP is assembled for a Launchpad page
- THEN `frame-src` MUST contain `https:` and no `*`

#### Scenario: Allow none adds nothing
- GIVEN the mode is Allow none
- WHEN the CSP is assembled
- THEN the listener MUST add no `frame-src` source

#### Scenario: Non-allow-listed hosts are never added
- GIVEN the mode is Only this list and only `status.example.com` is listed
- WHEN the CSP is assembled
- THEN `frame-src` MUST NOT contain any host absent from the list
- AND the app MUST NOT add a wildcard (`*`) to `frame-src`

#### Scenario: CSP contribution is scoped to LaunchPad pages
- GIVEN the CSP listener runs
- WHEN it contributes `frame-src` sources
- THEN it MUST use the app-scoped `IContentSecurityPolicy` (merged only into LaunchPad responses) and MUST NOT loosen the global instance CSP for unrelated apps

### Requirement: REQ-IFRAME-004 Sandbox the frame and degrade gracefully when the target refuses framing

The system MUST embed the target in a sandboxed iframe and, when the target site forbids framing, MUST render a clear fallback card instead of a blank frame. WCAG AA compliant.

#### Scenario: Sandbox attribute is always present
- GIVEN an iframe widget renders a permitted URL
- WHEN the iframe element is produced
- THEN it MUST carry a `sandbox` attribute
- AND the sandbox token set MUST be limited to the author-toggled tokens
- AND the sandbox MUST NEVER include `allow-top-navigation` (the frame cannot navigate the host page)

#### Scenario: Accessible frame title
- GIVEN an iframe widget with a configured title
- WHEN it renders
- THEN the iframe MUST expose that title via its `title` attribute for screen readers

#### Scenario: Target sends X-Frame-Options DENY
- GIVEN a permitted URL whose target responds with `X-Frame-Options: DENY` (or `Content-Security-Policy: frame-ancestors 'none'`)
- WHEN the widget attempts to load it
- THEN — because the target's framing refusal CANNOT be overridden by the embedder — the widget MUST detect the failed/blank load (no load event within a timeout, or a load event yielding an inaccessible/empty document)
- AND it MUST render a fallback card showing the title, a plain-language explanation, and an "Open in new tab" link to the URL
- AND it MUST NOT leave a silent blank frame on the dashboard

#### Scenario: Fallback state is not colour-only and is keyboard-reachable
- GIVEN the fallback card is shown
- WHEN a keyboard or screen-reader user reaches it
- THEN the failure state MUST be conveyed with an icon and text label, not colour alone
- AND the "Open in new tab" link MUST be focusable, activatable by keyboard, and announce that it opens in a new tab

#### Scenario: Loading and generic error states
- GIVEN an iframe widget is loading
- WHEN the frame has not yet loaded
- THEN the widget MUST show a loading indicator
- AND on any other load error (network failure, invalid URL) it MUST render the fallback card, never crash the dashboard

### Requirement: The outage state of an embedded report (REQ-IFRAME-005)

An embedded page or report SHALL show under its title where it comes from ("Embedded report · app.powerbi.com · signed in as <name>" when the connection signs in). When it cannot load, the card head SHALL show an "Outage" tag and the body SHALL say "The report could not be loaded", the cause and its time when the connection knows them ("gave an error today at 09:30: token expired"), with Reload and "Open in a new tab".

#### Scenario: Token expired

- **GIVEN** the Power BI connection failed at 09:30 with an expired token
- **THEN** the card shows Outage, the cause with 09:30, Reload and Open in a new tab


Content keys the widget reads for this (all optional): `kind` (`report` for an embedded report, otherwise a page) and `connection` (`{account, error, errorAt}`, what the connection behind the embed knows when one signs in). Without `connection.error`, the cause is what the widget found itself (the site refuses framing, could not be reached, did not finish loading, a network error) and the time is when it saw that.
