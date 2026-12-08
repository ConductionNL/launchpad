<p align="center">
  <img src="img/app-store.svg" alt="LaunchPad logo" width="80" height="80">
</p>

<h1 align="center">LaunchPad</h1>

<p align="center">
  <strong>Customizable multi-dashboard for Nextcloud — drag-and-drop widgets, templates, and smart visibility rules</strong>
</p>

<p align="center">
  <a href="https://github.com/ConductionNL/launchpad/releases"><img src="https://img.shields.io/github/v/release/ConductionNL/launchpad" alt="Latest release"></a>
  <a href="https://github.com/ConductionNL/launchpad/blob/main/LICENSE"><img src="https://img.shields.io/badge/license-EUPL--1.2-blue" alt="License"></a>
  <a href="https://github.com/ConductionNL/launchpad/actions"><img src="https://img.shields.io/github/actions/workflow/status/ConductionNL/launchpad/code-quality.yml?label=quality" alt="Code quality"></a>
  <a href="https://launchpad.conduction.nl"><img src="https://img.shields.io/badge/docs-launchpad.conduction.nl-green" alt="Documentation"></a>
</p>

---

Mirror: https://codeberg.org/Conduction/launchpad (read-only; work and issues on GitHub)

LaunchPad supercharges the Nextcloud dashboard. Create multiple personalized workspaces with drag-and-drop widgets, custom shortcut tiles, and smart visibility rules — then let admins roll out templates to entire teams. It works with every existing Nextcloud dashboard widget out of the box, supporting both the v1 and v2 Dashboard APIs. LaunchPad is available in the [Nextcloud App Store](https://apps.nextcloud.com/apps/launchpad).

📚 **[Step-by-step tutorials](https://launchpad.conduction.nl/docs/category/tutorials)** — user + admin walkthroughs with screenshots, kept in sync with the live UI via the [journeydoc](https://github.com/ConductionNL/hydra/blob/development/openspec/architecture/adr-030-journeydoc-pattern.md) capture spec.

## Test coverage

<!-- coverage:start -->
Measured test coverage: 95.6% of statements (PHP 96.2% of 32,721 statements, JavaScript 94.1% of 13,116 statements), at commit `6fae5e0d0` on 2026-11-23. The figures come from [`coverage-summary.json`](coverage-summary.json); refresh them with `composer coverage:publish`.
<!-- coverage:end -->

## Screenshots

<table>
  <tr>
    <td><img src="img/screenshot-dashboard.png" alt="Dashboard with drag-and-drop widget grid" width="320"></td>
    <td><img src="img/screenshot-widgets.png" alt="Widget picker and placement editor" width="320"></td>
    <td><img src="img/screenshot-admin.png" alt="Admin template management" width="320"></td>
  </tr>
  <tr>
    <td align="center"><em>Dashboard</em></td>
    <td align="center"><em>Widgets</em></td>
    <td align="center"><em>Admin Templates</em></td>
  </tr>
</table>

## Features

### Dashboard Management
- **Multiple Dashboards** — Create as many dashboards as you need and switch between them instantly
- **Drag-and-Drop Grid** — Position and resize widgets freely on a flexible GridStack-powered layout
- **Active Dashboard** — Set any dashboard as your default landing page
- **Dashboard Sharing** — Share dashboards with other users or groups

### Widget System
- **Widget Picker** — Browse and add from all available Nextcloud dashboard widgets (API v1 and v2)
- **Custom Tiles** — Add shortcut cards with icons, colors, and links to your most-used tools
- **Widget Styling** — Customize colors, borders, titles, and padding for each individual widget
- **Compulsory Widgets** — Admins can pin important widgets that users cannot remove

### Templates & Rules
- **Admin Templates** — Pre-configure dashboards and distribute them to user groups with one click
- **Permission Levels** — Choose view-only, add-only, or full customization per template
- **Conditional Visibility** — Show or hide widgets based on group membership, time of day, or date range
- **Default Dashboards** — Assign templates as the default for new users or specific groups

### Integrations
- **Nextcloud Dashboard API** — Full compatibility with v1 and v2 widget APIs
- **NL Design Theming** — Supports design token theming via the [NL Design](https://github.com/ConductionNL/nldesign) app
- **Responsive Layout** — Adapts grid columns and widget sizes to screen width

## Architecture

See [`docs/architecture.md`](docs/architecture.md) for the full architecture reference, including the app-manifest adoption (ADR-024), the runtime-only OR consumption policy, and the permission model on `oc_launchpad_dashboards`.

OR-backed widget development: [`docs/widgets/or-data.md`](docs/widgets/or-data.md).

```mermaid
graph TD
    A[Vue 2 Frontend] -->|REST API| B[LaunchPad PHP Backend]
    B --> C[(PostgreSQL / MySQL)]
    A -->|GridStack.js| D[Drag-and-Drop Grid]
    A -->|Dashboard API| E[Nextcloud Widgets v1/v2]
    B --> F[Admin Template Engine]
    B --> G[Conditional Rules Engine]
```

### Data Model

| Table | Description |
|-------|-------------|
| `oc_launchpad_dashboards` | Dashboard configurations and ownership |
| `oc_launchpad_widget_placements` | Widget positions, sizes, and styling |
| `oc_launchpad_conditional_rules` | Visibility rules (group, time, date) |
| `oc_launchpad_admin_settings` | Admin templates and global settings |

### Directory Structure

```
launchpad/
├── appinfo/           # Nextcloud app manifest, routes, navigation
├── lib/               # PHP backend — controllers, services, mappers, entities
│   ├── Controller/    # API controllers (dashboard, widget, admin)
│   ├── Service/       # Business logic layer
│   ├── Db/            # Mappers and entities (Doctrine ORM)
│   └── Settings/      # Admin settings panel
├── src/               # Vue 2 frontend — components, Pinia stores, views
│   ├── components/    # Reusable UI components (grid, widgets, tiles)
│   ├── store/         # Pinia stores (dashboards, widgets, settings)
│   └── views/         # Route-level views
├── img/               # App icons and screenshots
├── l10n/              # Translations (en, nl)
└── tests/             # PHPUnit tests
```

## Requirements

| Dependency | Version |
|-----------|---------|
| Nextcloud | 28 -- 33 |
| PHP | 8.1+ |
| PostgreSQL | 12+ |
| MySQL (alternative) | 8.0+ |

## Installation

### From the Nextcloud App Store

1. Go to **Apps** in your Nextcloud instance
2. Search for **LaunchPad**
3. Click **Download and enable**

### From Source

```bash
cd /var/www/html/custom_apps
git clone https://github.com/ConductionNL/launchpad.git
cd launchpad
composer install
npm install
npm run build
php occ app:enable launchpad
```

### Try it with Docker

The repository builds an evaluation image: the official Nextcloud image with launchpad and OpenRegister installed and enabled. It is meant for trying the app out and for test environments. For production, install the app from the Nextcloud App Store.

```bash
docker compose -f docker/docker-compose.yml up -d --build
```

Open http://localhost:8080/apps/launchpad/ and sign in as `admin` with password `admin`. The first start takes a minute or two. Set `NEXTCLOUD_ADMIN_PASSWORD` and `APP_PORT` to change the password and the port; `docker/docker-compose.yml` lists every setting. `docker compose -f docker/docker-compose.yml down -v` removes the stack and its data.

Released versions are published as `ghcr.io/conductionnl/launchpad`, so leaving out `--build` uses the published image.

### Run it on Kubernetes

`charts/launchpad` wraps the official [Nextcloud Helm chart](https://github.com/nextcloud/helm) and runs the same image with PostgreSQL:

```bash
helm dependency build charts/launchpad
helm install launchpad charts/launchpad --set nextcloud.nextcloud.host=launchpad.example.org
```

Change the passwords in `charts/launchpad/values.yaml` before you install it anywhere that matters.

## Development

### Start the environment

```bash
docker compose -f openregister/docker-compose.yml up -d
```

### Frontend development

```bash
cd launchpad
npm install
npm run dev        # Watch mode
npm run build      # Production build
```

### Code quality

```bash
# Unified gate (runs all checks below)
composer check:strict   # lint + phpcs + phpmd + phpstan + tests

# PHP
composer phpcs          # Check coding standards (0 errors enforced)
composer cs:fix         # Auto-fix issues
composer phpmd          # Mess detection (baseline: phpmd.baseline.xml)
composer phpstan        # Static analysis (baseline: phpstan-baseline.neon)
composer phpmetrics     # HTML metrics report

# Frontend
npm run lint            # ESLint
npm run stylelint       # CSS linting
```

> **Quality gate status** (as of the `launchpad-legacy-quality-cleanup` PR):
> - PHPCS: 0 errors (all 245 pre-existing errors cleared)
> - PHPMD: 222 violations baselined; ElseExpression (31) fixed outright.
>   Remaining debt: StaticAccess (ResponseHelper pattern), complexity.
>   Tracked in `phpmd.baseline.xml` — burn down in follow-up PRs.
> - PHPStan: passes with `phpstan-baseline.neon` (286 lines of pre-existing
>   issues, mostly `AuthorizedAdminSetting` type mismatches and `DataResponse`
>   generic types). Burn down tracked separately.

## Tech Stack

| Layer | Technology |
|-------|-----------|
| Frontend | Vue 2.7, Pinia, @nextcloud/vue |
| Build | Webpack 5, @nextcloud/webpack-vue-config |
| Grid | GridStack.js (drag-and-drop layout engine) |
| Backend | PHP 8.1+, Nextcloud App Framework |
| Data | PostgreSQL 12+ / MySQL 8.0+ (own tables) |
| Quality | PHPCS, PHPMD, phpmetrics, ESLint, Stylelint |

## Documentation

Full documentation is available at **[launchpad.app](https://launchpad.app)**

| Page | Description |
|------|-------------|
| [GitHub](https://github.com/ConductionNL/launchpad) | Source code and issue tracker |
| [Discussions](https://github.com/ConductionNL/launchpad/discussions) | Community Q&A and feature requests |

## Standards & Compliance

- **Accessibility:** WCAG AA (Dutch government requirement)
- **Theming:** NL Design System design tokens
- **Dashboard API:** Nextcloud Dashboard API v1 and v2
- **Authorization:** Nextcloud group-based permissions
- **Localization:** English and Dutch

## Related Apps

- **[NL Design](https://github.com/ConductionNL/nldesign)** — Design token theming for consistent look and feel
- **[OpenRegister](https://github.com/ConductionNL/openregister)** — Object storage layer
- **[OpenCatalogi](https://github.com/ConductionNL/opencatalogi)** — Publication and catalog management

## License

This project is licensed under the [EUPL-1.2](LICENSE).

### Dependency license policy

All dependencies (PHP and JavaScript) are automatically checked against an approved license allowlist during CI. The following SPDX license families are approved for use in dependencies:

- **Permissive:** MIT, ISC, BSD-2-Clause, BSD-3-Clause, 0BSD, Apache-2.0, Unlicense, CC0-1.0, CC-BY-3.0, CC-BY-4.0, Zlib, BlueOak-1.0.0, Artistic-2.0, BSL-1.0
- **Copyleft (EUPL-compatible):** LGPL-2.0/2.1/3.0, GPL-2.0/3.0, AGPL-3.0, EUPL-1.1/1.2, MPL-2.0
- **Font licenses:** OFL-1.0, OFL-1.1

Dependencies with licenses not on this list will fail CI unless explicitly approved in `.license-overrides.json` with a documented justification.

### License exceptions

| Package | Reason |
|---------|--------|
| `launchpad` | Own package - EUPL-1.2 licensed — approved 2026-03-15 |

## Authors

Built by [Conduction](https://conduction.nl) -- open-source software for Dutch government and public sector organizations.
