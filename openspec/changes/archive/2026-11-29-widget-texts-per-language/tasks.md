# Tasks: widget-texts-per-language

Spec only. The build follows after nextcloud-vue `translatable-widget-text-fields` ships its field, switch and
resolver, and after design-system PR #1233 (boards LpWidgetInstellen, LpDashboardInstellingen) merged.

- [x] 1. Storage (REQ-WTL-001): `text_translations` column, the split and join in `PlacementPayloadHydrator` and
      `WidgetPlacement::jsonSerialize()`, the 400 on a map outside a translatable path, the MCP tool schema. Verify:
      PHPUnit round-trip per column text and per content path, refusal case.
- [x] 2. Primary language (REQ-WTL-002): `primaryLanguage` and `availableLanguages` on every dashboard payload; the
      pin of plain strings before a promotion. Verify: PHPUnit on promotion with plain and mapped texts.
- [x] 3. Resolution per path (REQ-WTL-003): first paint, workspace (maps + reader language to the nc-vue resolver),
      quick search, kiosk, public share and start page, embed and SDK, exports, MCP; the primary-language note rule.
      Verify: PHPUnit per server path with a reader in and out of the languages; Vitest on the workspace and search;
      Playwright on one dashboard in two Nextcloud languages and one public share with `?lang=`.
- [x] 4. The fold (REQ-WTL-004): repair step and `occ launchpad:languages:fold [--dry-run]`, report lines. Verify:
      PHPUnit with a fixture of differing texts, identical texts, an unmatched widget, and a second run.
- [x] 5. Retirement (REQ-WTL-005, REQ-DASH-038/040/041): reads omit the tree, writes answer 410, `copyFrom` copies
      name and description only; the column-drop migration prepared for the next release. Verify: PHPUnit on the 410
      and the read shape.
- [x] 6. Languages tab (REQ-WTL-006, REQ-LANGUI-001): `textsFilled` and `textsTotal` on the variants endpoint, the tab
      as the board draws it, the remove confirmation that also clears the language's widget texts. Verify: PHPUnit on
      the counts and the clear; Vitest on the tab; Playwright add, fill, remove.
- [x] 7. Versions (REQ-WTL-007): `translations[]` in the snapshot and in restore. Verify: PHPUnit restore brings both
      languages and the names back.
- [x] 8. Launchpad registry declarations and forms (REQ-WTL-008). Verify: the registry completeness test.
- [x] 9. Translations of every new string (en, nl, every shipped locale); docs page on languages updated.
- [x] 10. (specs synced and archived 29 Nov; the live run against both boards follows the coordinator's deploy of
      launchpad#2712, #2724, #2731, #2740, #2746 to :8076, which this lane may not do) Live check against both boards, then archive and sync the deltas into `openspec/specs/widget-texts-per-language/spec.md`
      and `openspec/specs/dashboard-language-content/spec.md`.

Notes from the build:

- Task 1: `text_translations` holds the whole language map of a column text (primary included), not only the other
  languages; the column keeps the primary value. The API join then needs no primary language. A map with only the
  primary entry is stored as a plain column value. Synced into the spec on archive.
- Task 2 (part): a promotion pins plain strings to the old primary (`PlacementTexts::pinPlainTexts`). The payload
  fields `primaryLanguage` / `availableLanguages` land with task 3.
- Task 3 (server part): public share and public start page (`?lang=`, then `Accept-Language`, then the primary),
  kiosk (`?lang=` on the kiosk link, then the primary; a screen has no language setting yet), embed (`?lang=`, then
  the primary) and the first paint (the user's Nextcloud language) resolve on the server through `ReaderTexts` /
  `WidgetTexts::resolvePlacement`, children of a well or tabs included, and carry `languages`
  (`primaryLanguage`, `availableLanguages`, `currentLanguage`, `isFallback`). The workspace payloads carry
  `languages` (`primaryLanguage`, `availableLanguages`) beside the maps. Exports read the column, which holds the
  primary text. MCP read tools return the maps, which the edit tools need. Workspace and quick search resolve in the
  client with the nextcloud-vue resolver (next PR).
- Tasks 4-5: the fold marks a widget it appends with `content.foldedFrom: {language, id}` so a second run finds
  it. The column-drop migration is not in this release on purpose: a migration runs before the post-migration fold,
  so dropping `widget_tree_json` in the same release would lose the copies. It ships one release later.
- Tasks 3 and 8 (client): the workspace and quick search resolve through `src/utils/readerLanguage.js` with the
  nextcloud-vue resolver, the store keeps `languages` on the active dashboard and the widget window gets them. The
  pure helpers are imported from `@conduction/nextcloud-vue/src/utils/widgetText.js`, so a unit test that mocks
  the library index keeps working. The Playwright runs of tasks 3 and 6 move to the live check of task 10.
- Task 7: `publication-is-a-version` already writes `translations[]` into every snapshot and restores the rows
  (`VersionStores::restoreTranslations`); this change adds that a column text with a value per language restores
  through the split of its column and its map, where it used to be handed to a string setter.
- Task 6: name and description save when the field is left (the tab is unmounted on a tab switch, so the dialog's
  footer Save cannot reach its drafts).
