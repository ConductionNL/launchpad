---
kind: spec
depends_on: []
chain: []
---

# Proposal: announcement-texts-per-language

## Why

Ruben, 1 December 2026 (via apps-extra-4a): "let's spec and make announcements multilingual now". The demo language
check of that morning found the announcements of the zuiddrecht-boards and frankendesk-boards seeds in English for a
Dutch reader, while every widget text around them was Dutch. Since `widget-texts-per-language` (archived 29 Nov) a
widget text holds a value per language and every render path shows the reader's language. An announcement is not a
widget: its title and text live in `oc_launchpad_announcements` as one string each. So the one item on a start page
that every employee is asked to read is the one item that cannot be translated.

This change gives an announcement's texts the same shape and the same reading rule as a widget text. It invents
nothing new: storage, API shape, fallback and per-path reader language follow REQ-WTL-001 and REQ-WTL-003, and the
form uses nextcloud-vue's `CnTranslatableTextField` and resolver (REQ-TWT-001 to 005).

## What changes

New capability `announcement-texts-per-language`:

- **REQ-ATL-001 (added)**: which texts are translatable. Title and text. Category stays one value (it is the follow
  key and the widget filter). An announcement has no stored acknowledgement prompt or link label: the read row's words
  are Launchpad's own translated strings, and a widget's acknowledgement prompt is already a widget text
  (REQ-WTL-008).
- **REQ-ATL-002 (added)**: storage and API. A text is a plain string (the announcement's primary language) or a
  `{lang: text}` map. The `title` and `body` columns keep the primary value; the whole map goes in a new JSON column
  `text_translations`. The API accepts and returns one shape; a map on any other field is refused with 400.
- **REQ-ATL-003 (added)**: the primary language is a field of the announcement, `language`, not the instance default.
  A new announcement takes the author's Nextcloud language; existing rows are pinned to the instance default at
  migration time. Making another language primary moves texts, never changes their language.
- **REQ-ATL-004 (added)**: every path shows the reader's language, else the primary, else the first non-empty value:
  widget, banner, first paint, own view, notifications, summary mail, Seen and confirmed and its CSV, the
  Announcements tab list; kiosk, public share and embed resolve with the same requested language as the dashboard
  around them and send no other language.
- **REQ-ATL-005 (added)**: the demo seed writes announcement texts as maps from `<seed>.<lang>.json`, as it writes
  widget texts since launchpad#2816.
- **REQ-ATL-006 (added)**: news imported from an external feed stays single-language.

In `announcements`:

- **REQ-ANN-006 (modified)**: the form edits Title and Text per language behind a language switch, with "Add
  language", the primary marked, and the hint "Shown in the primary language" where a translation is missing; the
  preview follows the chosen language.

## Out of scope

Automatic translation. A language switch for the reader: their Nextcloud language decides. Translating the category.
Translating comments (they are the readers' own words, stored by Nextcloud's comments service).
