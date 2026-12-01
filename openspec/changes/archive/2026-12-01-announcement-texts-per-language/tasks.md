# Tasks: announcement-texts-per-language

Spec only in this pass (lp-ann-langs-spec). The build follows the board: design task lp-ann-langs-board draws the
per-language editing and the missing-translation hint on `LpEditAnnouncement` and `LpAnnouncements`; lp-ann-langs-build
builds to it.

- [x] 1. Storage (REQ-ATL-002): migration adding `text_translations` (JSON, nullable) and `language` (string 10) to
      `oc_launchpad_announcements`, `language` filled with the instance default once; the split in `AnnouncementInput`,
      the join in `Announcement::jsonSerialize()` for the manager API, the 400 on a map outside `title` and `body`, the
      required primary title. Verify: PHPUnit round trip (map, plain, primary-only map), refusal on `category`, missing
      primary title, migration fill.
- [x] 2. Primary language (REQ-ATL-003): the author's language on create, "Make primary" swap in one write, `language`
      and the language list on the manager API. Verify: PHPUnit on create in nl, on the swap, and on an instance default
      change after migration.
- [x] 3. Resolution per path (REQ-ATL-004). Server side built (lp-ann-langs-build part 1): every path listed, with
      PHPUnit in AnnouncementTextsTest, PublicWidgetReadServiceTest and DemoSeedServiceTest; the readers' components
      receive plain strings. The manage list and the edit dialog resolve the maps on the client (the dialog edits the
      primary language and keeps the others until task 4). Part 3: Playwright
      tests/e2e/announcement-texts-per-language.spec.ts (a reader in en, then nl: banner and API, field fallback)
      green on an own NC 34 sandbox; the widget and banner components render the server's plain strings
      unchanged, so their existing Vitest suites cover them.: reader endpoints (`index`, `show`, `read-state`), `FirstPaintNotices`,
      `Notifier::prepare()` for both subjects (by uuid, stored title when gone), `SummaryMailContent`, the manage list
      and `AnnouncementReceiptReport` (CSV), `PublicWidgetSources` with the dashboard's requested language; reader
      payloads carry `language` and `isFallback` and no other language. Client: widget, banner and own view render the
      resolved strings. Verify: PHPUnit per server path with a reader in and out of the languages; Vitest on the widget
      and banner; Playwright: pieter (zuiddrecht) and ines (frankendesk) in en see English announcements, after
      `occ user:setting <user> core lang nl` the same announcements and their read row are Dutch.
- [x] 4. The form (REQ-ANN-006 modified): extract the widget window's language switch from `CnAddWidgetModal` into a
      nextcloud-vue component (base main, release, raise the dependency); the dialog provides `WIDGET_TEXT_LANGUAGE`,
      Title and Text as `CnTranslatableTextField`, Add language, Make primary, Remove language with confirmation, the
      hint, the preview in the active language; to the board. Verify: Vitest on the dialog; Playwright add Dutch, save,
      read as a Dutch reader.
      Built (lp-ann-langs-build part 2): nextcloud-vue#2622 + #2624 (CnLanguageSwitch, 2.278.x); the dialog with
      the switch, Add language from the Languages tab's list, Make primary, Remove language with confirmation, the
      preview in the active language. Live on NC 34: added German to the seeded wiki notice, saved; a German reader
      gets the German title and the English text with isFallback.
- [x] 5. Demo seed (REQ-ATL-005): `DemoSeedLanguages` maps announcement `title` and `body`; zuiddrecht-boards and
      frankendesk-boards ship nl strings for every announcement title and non-empty text; category per D7. Verify:
      PHPUnit on the seed with and without `--lang`, the seed integrity test.
- [x] 6. Feed items (REQ-ATL-006): no code; a test that the news widget payload holds no maps.
      NewsWidgetServiceTest::testFeedItemsAreNeverLanguageMaps.
- [x] 7. Translations of every new string (part 2: the one new form string in all 37 locales, parity green);
      docs/features/announcements.md and the demo-seed page. (en, nl, every shipped locale via the l10n tooling); docs page on
      announcements and on languages updated (`docs/features/`).
- [x] 8. Live check against the boards, then archive and sync the deltas into
      `openspec/specs/announcement-texts-per-language/spec.md` and `openspec/specs/announcements/spec.md`.
      Done 1 Dec 2026 (lp-ann-langs-build part 3): live on NC 34 the form as LpEditAnnouncement draws it (switch,
      Add language, menu, preview per language; compdiff not run), readers in en/nl/de; deltas synced.
