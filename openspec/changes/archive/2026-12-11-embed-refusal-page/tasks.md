# Tasks: embed-refusal-page

- [x] 1. `EmbedRefusalPage`: page-load detection and the refusal page response (status, headers, frame-ancestors any,
  no-store). PHPUnit: `EmbedTokenMiddlewareTest::testARefusedRenderLoadedAsAFrameIsAPageThatTellsTheSdkWhy`,
  `testARefusedRenderFetchedByAnApiClientOrOnTheDataRouteStaysJson`
- [x] 2. `src/embed-refused.js` answers init with the refusal to its parent at the asking origin. Vitest:
  `src/__tests__/embed-refused.spec.js` (3 tests)
- [x] 3. e2e: `tests/e2e/embed-sdk.spec.ts` "render() rejects at once with the refusal code for a forged or a revoked
  token" (@e2e embedded-analytics::68-error-handling-in-sdk).
- [x] 4. Live: NC 34.0.7 + PostgreSQL 16, OR main, php -S: render route with `Sec-Fetch-Dest: iframe` answers 401
  text/html with `frame-ancestors 'self' *` and the WWW-Authenticate header; without it 401 JSON as before. embed-sdk.spec
  3/3 (forged -> `invalid_token`, revoked -> `token_revoked`, both well inside the 20 s SDK timeout);
  with APCu as the local memcache, embedded-analytics + embedded-analytics-admin + embed-sdk 18/18 (without a memcache
  "a token answers 429 once its burst is spent" is red: the rate bucket needs one).
