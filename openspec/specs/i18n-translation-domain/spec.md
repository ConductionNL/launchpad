# i18n-translation-domain Specification

## Purpose
Every translated string in LaunchPad's frontend is looked up under the domain its shipped l10n bundles register
under, so a Dutch user reads Dutch and a mismatched domain is caught by lint rather than shown as English.

## Requirements

### Requirement: REQ-I18N-001 All `t()`/`n()` calls MUST use the domain the shipped l10n bundles register under

Every call to `t(app, …)` or `n(app, …)` from `@nextcloud/l10n` in `src/**/*.vue` and `src/**/*.js` MUST pass the same `app` (translation domain) string that the app's shipped `l10n/<lang>.js` bundles register
under via `OC.L10N.register(app, …)`. A mismatched domain string causes
`translate()`/`translatePlural()` to silently fall back to the raw
(English) source text on every locale, with no error or warning.

#### Scenario: Health panel renders in the active locale

@e2e exclude covered by src/__tests__/translationDomainDutch.spec.js 'renders the Health panel in Dutch' and 'names the health badge states in Dutch' (vitest): renders the component with the shipped l10n/nl.js registered as the page registers it; a locale switch in a browser adds nothing to that

- **GIVEN** a Nextcloud session with locale `nl`
- **WHEN** the admin opens the LaunchPad Health panel
  (`HealthPanel.vue`)
- **THEN** the "Health" / "Checking…" / "Check again" strings MUST
  render in Dutch, matching the translations present in `l10n/nl.js`
- **AND** the health badge (`HealthPingBadge.vue`) MUST render its
  "Online" / "Degraded" / "Offline" state in Dutch

#### Scenario: Widget context menu renders in the active locale

@e2e exclude covered by src/__tests__/translationDomainDutch.spec.js 'renders the widget context menu entry "Who sees this widget?" in Dutch' (vitest): renders the component with the shipped l10n/nl.js registered as the page registers it; a locale switch in a browser adds nothing to that

- **GIVEN** a Nextcloud session with locale `nl`
- **WHEN** a user opens the widget right-click context menu
  (`WidgetContextMenu.vue`, labels from `src/utils/widgetMenuActions.js`)
- **THEN** the "Who sees this widget?" entry MUST render in Dutch

#### Scenario: Lint guard catches a mismatched domain literal

- **GIVEN** a developer adds `t('mydash', 'New string')` to a `src/`
  file
- **WHEN** `npm run lint` runs
- **THEN** the translation-domain lint guard MUST fail with the
  offending file:line, before the change can be merged

@e2e exclude a CLI check, not a browser behaviour: scripts/lint-translation-domain.js runs in npm run lint; with t('mydash', 'New string') added to a src/ file it exits 1 and names the file:line (checked 19 Dec 2026)
