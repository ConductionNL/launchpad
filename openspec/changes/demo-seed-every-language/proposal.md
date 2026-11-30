---
kind: spec
depends_on: []
chain: []
---

# Proposal: demo-seed-every-language

## Why

Ruben, 30 November 2026: the Zuiddrecht demo starts in English and each user switches to Dutch on their own. Today
`occ launchpad:demo:load` installs a seed in one language: `--lang=en` swaps the English strings of
`zuiddrecht-boards.en.json` into the seed, so a user whose Nextcloud language is Dutch sees English too. LaunchPad can
already hold a widget text per language (widget-texts-per-language REQ-WTL-001) and a dashboard name per language
(dashboard-language-content REQ-DASH-038); the seed does not use either.

## What changes

In `demo-data-showcases`:

- **REQ-DEMO-013 (new)**: without `--lang`, the loader installs every language the seed ships. Each translatable widget
  text (the column texts and the paths of `lib/widget-text-paths.json`) becomes a `{lang: text}` map of the seed's
  source language and each `<seed>.<lang>.json`; each dashboard gets one `oc_launchpad_dash_translations` row per
  language with the source language as primary. Texts that hold one value (catalogue, announcements) are written in the
  language the command resolves. `--lang` installs one language, as before.
- A seed names its source language in a top-level `language` field; `zuiddrecht-boards` is `nl`. The loader is not
  tied to one seed, so a seed with an English source and a Dutch translation installs the same way.

## Out of scope

The bundled showcases (REQ-DEMO-007) keep their own language handling.
