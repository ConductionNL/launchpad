# Delta: demo-data-showcases

## ADDED Requirements

### Requirement: REQ-DEMO-013 The demo seed installs every language it ships

A demo seed SHALL name its source language in a top-level `language` field (`en` when it has none). Each
`data/demo-seed/<seed>.<lang>.json` the seed ships SHALL be one more language of it. Without `--lang`,
`occ launchpad:demo:load` SHALL write every one of those languages: each widget text that holds a value per language
(`customTitle`, `tileTitle`, `acknowledgementPrompt` and the content paths of `lib/widget-text-paths.json` for the
widget's type, child placements of a container or tabs widget included) SHALL be a `{lang: text}` map of the source
text and each translation of it (widget-texts-per-language REQ-WTL-001), and each seeded dashboard SHALL have exactly
one `oc_launchpad_dash_translations` row per language, with its name and description in that language and the source
language as the primary (dashboard-language-content REQ-DASH-038). A text that has no translation stays a plain
string. A text that holds one value only (the app catalogue, announcements, widget settings outside the declared
paths) SHALL be written in the language the command resolves (the language of the seed's first user, then the server's
default language) when the seed ships it, and in the source language otherwise. With `--lang=<code>` the loader SHALL
install that one language as plain texts with one primary translation row per dashboard.

#### Scenario: An English reader and a Dutch reader of the same seed
@e2e exclude the loader is an occ command with no browser surface; pinned by tests/Unit/Service/DemoSeedServiceTest.php::testEveryShippedLanguageIsWrittenAsMaps and the live run in the change's tasks.md

- **GIVEN** the `zuiddrecht-boards` seed (source `nl`) ships `zuiddrecht-boards.en.json`
- **WHEN** an administrator runs `occ launchpad:demo:load`
- **THEN** the header of Vandaag holds the title `{"nl": "Vandaag", "en": "Today"}`
- **AND** Vandaag has a translation row `nl` named Vandaag, marked primary, and a row `en` named Today
- **AND** a user whose Nextcloud language is English sees Today, and after switching to Dutch sees Vandaag

#### Scenario: A seed written in English
@e2e exclude no seed with an English source ships yet; pinned by tests/Unit/Service/DemoSeedLanguagesTest.php

- **GIVEN** a seed with `"language": "en"` that ships `<seed>.nl.json`
- **WHEN** the seed loads without `--lang`
- **THEN** its translation rows are `en` (primary) and `nl`, and its widget texts are maps with `en` first

#### Scenario: One language on request
@e2e exclude an occ option with no browser surface; pinned by tests/Unit/Service/DemoSeedServiceTest.php::testEnglishRunTranslatesInPlace

- **GIVEN** the `zuiddrecht-boards` seed
- **WHEN** an administrator runs `occ launchpad:demo:load --lang=en`
- **THEN** every widget text is a plain English string
- **AND** each dashboard has one translation row, `en`, marked primary
