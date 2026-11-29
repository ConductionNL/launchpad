# Design: widget-texts-per-language

## D1. One tree, texts per language, not one tree per language

The placements in `oc_launchpad_widget_placements` are the one widget tree. A language adds values to text fields,
never widgets, positions or settings. This is what the decision says, and it is what the code already does: no render
path ever read a translation row's `widgetTreeJson`.

## D2. Two storage forms, one API shape

- Content JSON (`content`): a translatable path (nextcloud-vue REQ-TWT-002/006, plus REQ-WTL-008) holds the plain
  string or the language map in place. No schema change, no reader breaks: a plain string stays valid.
- Column texts (`custom_title`, `tile_title`, `acknowledgement_prompt`): the column keeps the primary value, so first
  paint, quick search, exports, MCP and every SQL that reads the column keep working. The other languages go in one
  new nullable JSON column `text_translations`: `{ "customTitle": { "en": "..." }, "tileTitle": { ... } }`.
  `PlacementPayloadHydrator` splits an incoming map; `WidgetPlacement::jsonSerialize()` joins them back, so the API
  shows one shape everywhere.

Rejected: JSON inside the VARCHAR columns (breaks every column reader at once); a separate translations table per
placement (a second tree by another name, and a join on every render).

## D3. The primary language

The primary translation row's `languageCode` is the dashboard's primary language. A plain string means "primary".
Promoting another language (REQ-DASH-043) first rewrites every plain string on the dashboard to a one-entry map
keyed by the old primary, then switches. No text changes language by a promotion.

## D4. Reader language per render path

| Path | Reader language | Where resolved |
|---|---|---|
| Workspace SPA | `getLanguage()` of the signed-in user | client, nextcloud-vue resolver |
| First paint shell | `IFactory::getUserLanguage()` | server |
| Quick search | the user's language | client |
| Kiosk | the screen's `language` setting, else `?lang=`, else primary | server payload, resolved |
| Public share, public start page | `?lang=`, else the browser's `Accept-Language`, else primary | server payload, resolved |
| Embed (iframe, SDK) | `?lang=` on the embed URL, else the embedding page's `lang`, else primary | server payload, resolved |
| Exports (PDF, PNG, CSV, Excel) | the export's language setting, else the owner's language | server |
| MCP tools | the calling user's language; the edit tools see the maps | server |

Public paths resolve on the server and send plain strings: an anonymous reader never receives every language.

## D5. The fold

For every dashboard, for every non-primary translation row whose `widgetTreeJson` is not null: parse it, match each
copy placement to a live placement by `id` (then by `uuid` when present). For each translatable path where the copy's
text is non-empty and differs from the live primary value, set that language's value on the live placement. A copy
placement with no live match is appended to the one tree, hidden (`isVisible = 0`), at the end, with its texts under
that language, and named in the fold report (dashboard, language, widget type, title). The owner decides whether to
show it or delete it. The primary row's copy is ignored: the live placements are the authority. The fold runs as a
repair step and as `occ launchpad:languages:fold [--dry-run]`, idempotent, and writes a report line per dashboard.

Rejected: dropping unmatched widgets (data loss); showing them to everyone (a widget nobody saw before appears on
every reader's dashboard); a language condition on visibility (a new rule for one migration case).

## D6. Retiring `widgetTreeJson`

Release N: the fold runs, reads omit `widgetTreeJson`, writes with it answer 410 naming the widget window. Release
N+1: the column is dropped. `GET /api/dashboards/{uuid}/resolved` keeps name, description, `currentLanguage`,
`isFallback`, `availableLanguages`, `primaryLanguage`; it never carried a rendered tree a client used.

## D7. Completeness

The Languages tab counts, per language, the translatable fields on the dashboard whose primary value is non-empty
(the denominator) and how many of those have a non-empty value in that language. The server computes it in
`GET /api/dashboards/{uuid}/translations` as `textsFilled` and `textsTotal` per variant, so the tab and the window
agree.

## D8. Versions and drafts

Every per-language value sits in a placement, so every existing snapshot (`placements[]`) already carries all
languages. The snapshot gains `translations[]` (name, description, language, primary) so a restore brings the names
back too. The draft of edit mode is the same tree, so a draft covers all languages. `publication-is-a-version`
builds on this: a published version is one tree for every reader.
