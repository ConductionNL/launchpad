# embedded-analytics Delta: embed-refusal-page

## MODIFIED Requirements

### Requirement: REQ-EMB-006 — JS-SDK exposes render, event, and resize APIs

(Only scenario 6.8 changes; the requirement text and its other scenarios stay as they are.)

#### Scenario: 6.8 — Error handling in SDK

GIVEN the host page calls `render()` with a forged, expired or revoked token
WHEN the iframe loads the render route
THEN the render route responds with the refusal's status (401 for an invalid, expired or revoked token) and, because a
  browser loads it as a frame (`Sec-Fetch-Dest: iframe`, or an Accept that asks for HTML first), a tiny page that holds
  only the refusal's code and message, never the subject; any page may frame it. A request that is not a page load (an
  API client, the `/data` route) still gets the JSON refusal
  AND that page answers the SDK's `launchpad-embed:init` with an error message to its parent, at the origin that asked:
  ```javascript
  window.parent.postMessage({
    type: 'launchpad-embed:error',
    nonce: '<the init nonce>',
    error: 'invalid_token',
    message: 'The token is invalid'
  }, '<the origin that sent init>')
  ```
  AND the SDK's promise rejects at once (not on its timeout) with an error whose `code` is the refusal's code:
  ```javascript
  embed.catch((err) => {
    console.error('Failed to load widget:', err.code, err.message);
  });
  ```
