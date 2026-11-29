# Delta: iframe-embed-widget

## MODIFIED Requirements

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
