---
status: done
---

# REST API reference

## Purpose

LaunchPad ships `openapi.json`, an OpenAPI 3.1 reference of its JSON API, generated from `appinfo/routes.php` and the controllers by `composer openapi:generate` and never edited by hand. Every operation states whether integrators may build on it, and `composer check:strict` fails when the reference and the routes drift apart. The document is served by the API itself (see `api-contract`).

## Requirements

### Requirement: LaunchPad ships a generated OpenAPI reference (REQ-RAPI-001)

LaunchPad MUST ship `openapi.json` (OpenAPI 3.1) at the repository root, generated from `appinfo/routes.php` and the controllers, documenting every route with its method, path, parameters, request body, response shapes and required authentication.

#### Scenario: Integrator reads the dashboard endpoints

@e2e exclude covered by tests/Unit/Middleware/Support/OpenApiStabilityTest.php::testTheDashboardListSitsUnderTheVersionedBaseAndAcceptsAnAppPassword (phpunit)

- **GIVEN** Mark, an integrator, opens the LaunchPad API page in the documentation
- **WHEN** he looks up listing dashboards
- **THEN** he finds `GET /dashboards` under the base `/index.php/apps/launchpad/api/v1` with its response fields, "Needs a signed-in Nextcloud user" and the basic scheme "A Nextcloud user name with an app password."

### Requirement: Every operation states its stability (REQ-RAPI-002)

Every operation MUST carry `x-launchpad-stability` of `public` or `internal`. A public operation MUST only change after a deprecation notice in the changelog.

#### Scenario: Internal route marked

@e2e exclude covered by tests/Unit/Middleware/Support/OpenApiStabilityTest.php::testTheVisibilityPreviewRouteIsInternalAndTheDashboardListIsPublic (phpunit)

- **GIVEN** the route LaunchPad's own admin page uses to preview visibility rules
- **WHEN** Mark reads its entry
- **THEN** its operation carries `x-launchpad-stability: internal`

### Requirement: The reference cannot drift from the routes (REQ-RAPI-003)

`composer check:strict` MUST fail when a route in `appinfo/routes.php` has no operation in `openapi.json`, or when regenerating the file changes it.

#### Scenario: New route without documentation

- **GIVEN** a developer adds a route to `appinfo/routes.php` and does not regenerate `openapi.json`
- **WHEN** they run `composer check:strict`
- **THEN** `lint:openapi` fails and names the undocumented route

@e2e exclude covered by OpenApiRouteCoverageTest::testAnUndocumentedRouteFails (phpunit): lint:openapi (scripts/lint-openapi.php, in composer check:strict) fails on OpenApiRouteCoverage::problems(), which names the undocumented route
