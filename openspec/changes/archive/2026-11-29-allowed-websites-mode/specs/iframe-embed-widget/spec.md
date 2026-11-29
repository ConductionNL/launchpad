## MODIFIED Requirements

### Requirement: REQ-IFRAME-003 Contribute allow-listed hosts to the frame-src CSP

The system MUST add every allow-listed host to the app's Content-Security-Policy `frame-src` directive so Nextcloud's own CSP permits the frame to load. When the allowed websites mode is Allow all (REQ-ASET-022) the system MUST add the scheme source `https:` instead; when it is Allow none it MUST add no host from the allowed websites.

#### Scenario: Allow-listed host is added to frame-src
- GIVEN the admin allow-list contains `status.example.com`
- WHEN LaunchPad handles the `AddContentSecurityPolicyEvent`
- THEN the app `IContentSecurityPolicy` MUST include `https://status.example.com` in its `frame-src` directive

#### Scenario: Non-allow-listed hosts are never added
- GIVEN the allowed websites mode is Only this list and the admin allow-list contains only `status.example.com`
- WHEN the CSP is assembled
- THEN `frame-src` MUST NOT contain any host absent from the allow-list
- AND the app MUST NOT add a wildcard (`*`) to `frame-src`

#### Scenario: Allow all opens frame-src to https only
- GIVEN the allowed websites mode is Allow all
- WHEN the CSP is assembled
- THEN `frame-src` MUST include `https:`
- AND it MUST NOT include `*` or `http:`

#### Scenario: CSP contribution is scoped to LaunchPad pages
- GIVEN the CSP listener runs
- WHEN it contributes `frame-src` hosts
- THEN it MUST use the app-scoped `IContentSecurityPolicy` (merged only into LaunchPad responses) and MUST NOT loosen the global instance CSP for unrelated apps
