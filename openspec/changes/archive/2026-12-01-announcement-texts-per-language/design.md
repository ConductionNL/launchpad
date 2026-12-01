# Design: announcement-texts-per-language

## D1. Same shape and rule as a widget text

An announcement text is what a widget text is since `widget-texts-per-language`: a plain string, meaning the primary
language's value, or a `{lang: text}` map. A reader sees their language, else the primary, else the first non-empty
value. The client resolves with nextcloud-vue's `resolveWidgetText` / `widgetTextIn` (REQ-TWT-005); the server with
the same rule `ReaderTexts` applies to placements (REQ-WTL-003). No second resolver is written.

## D2. Which texts

`title` and `body`. The other stored fields are not prose a reader reads in a language:

- `category` is the key readers follow (REQ-ANN-003), the widget's category filter and the notification subject's
  first part. Translating it would split one category into one per language, so followers of "Privacy" would miss
  "Privacy (nl)". It stays one value. A category that needs to read well in two languages is named so it does
  (for example "zuiddrecht.nl").
- `kind`, `level`, `targetGroups`, dates and switches are not text.
- An announcement has no stored acknowledgement prompt or link label. The read row ("Read", "Confirm before 30
  October"), Open and Manage are Launchpad's own strings, already translated by l10n. The acknowledgement prompt of the
  acknowledgement widget is a widget text (REQ-WTL-008) and already per language.
- Comments are the readers' own words, stored by Nextcloud's comments service, and are not translated.

## D3. Storage: the column keeps the primary, the map goes beside it

As for the placement column texts (REQ-WTL-001 and the build note of its task 1): `title` and `body` keep the primary
language's value, so every reader of the columns keeps working unchanged (the list SQL, the follow notifier, the
reminder, the summary mail, the receipts CSV, search). A new nullable JSON column `text_translations` holds the whole
map per field, primary included: `{"title": {"en": "...", "nl": "..."}, "body": {...}}`. A map with only the primary
entry is stored as a plain column value and `text_translations` stays null. `Announcement::jsonSerialize()` joins
column and map for the manager API; the hydrator in `AnnouncementInput` splits an incoming map.

Rejected: JSON inside the `title` VARCHAR (breaks every column reader at once); a translations table (a join on every
widget render for two fields).

## D4. The primary language is a field of the announcement

Two candidates were weighed:

- **The instance default language.** No new field. But when an administrator changes the instance default, every
  plain-string announcement silently changes language: a Dutch text would be served as the "English" value. That is
  exactly what REQ-WTL-002 forbids for dashboards ("no text changes language").
- **A per-announcement `language` field (chosen).** A plain string always means the language it was written in. It
  matches dashboards, whose primary is per dashboard. It costs one short column.

A new announcement's `language` is the author's Nextcloud language (`IFactory::getUserLanguage`), as the language
they type in; the form shows it as the primary and lets them pick another before the first save. Existing rows get
the instance default (`default_language`, else `en`) written into the column by the migration, so they are pinned
too. "Make primary" on another language swaps: the column takes that language's value, the old primary's value moves
into the map, `language` changes; no text changes language.

## D5. Reader language per path

| Path | Reader language | Resolved |
|---|---|---|
| Announcements widget, own view (`GET /api/announcements`, `/{uuid}`) | signed-in user's Nextcloud language | server |
| Notice banner and first paint notices (`FirstPaintNotices`) | signed-in user's language | server |
| Notifications `announcement_published`, `announcement_reminder` | the recipient's language, in `Notifier::prepare()` | server |
| Summary mail (`SummaryMailContent`) | the recipient's language | server |
| Announcements tab list, Seen and confirmed, its CSV | the manager's language | server |
| Kiosk, public share, public start page, embed (`PublicWidgetSources`) | the requested language of the page's dashboard (REQ-WTL-003: kiosk `?lang=`; share `?lang=` then `Accept-Language`; embed `?lang=` then the embedding page), then the announcement's primary | server |
| Edit dialog (`GET /api/announcements/manage`, create, update) | none: the maps | client |

Reader endpoints send plain strings plus `language` (the language shown) and `isFallback`; they never send the other
languages, so a reader's payload does not grow with every language. Only the manager endpoints carry maps.

The notifications store the uuid as their object and the title at send time as their parameter. `prepare()` reads
the announcement by uuid and resolves the title in the recipient's language; when the announcement is gone it uses
the stored title.

## D6. The form

The dialog (board `LpEditAnnouncement`) provides `WIDGET_TEXT_LANGUAGE` to its fields, as `CnAddWidgetModal` does,
and renders Title and Text with `CnTranslatableTextField` (`as="text"` and `as="markdown"`). Above Title sits the
language switch drawn like the widget window's (REQ-TWT-003): the announcement's languages as pressed buttons, the
primary marked "primary", and "Add language" with the language list of the dashboard Languages tab. A language
without a value shows the primary value as placeholder and the hint "Shown in the primary language (English) until
you fill this in". The preview at the right follows the active language. The switch markup lives inside
`CnAddWidgetModal` today; the build extracts it into a nextcloud-vue component first (base main, release, raise the
dependency) rather than copying it, unless that extraction breaks the modal's own tests.

Validation: the primary title is required (REQ-ANN-001's existing rules); a non-primary title or text may be empty.
Removing a language from the switch removes its values after a confirmation.

## D7. Demo seed

`DemoSeedLanguages` already turns the English seed texts of widgets into maps with every `<seed>.<lang>.json` string
(launchpad#2816). The same pass covers each `announcements[]` entry's `title` and `body`: without `--lang` they become
maps with the seed's primary language as `language` (zuiddrecht-boards and frankendesk-boards: `en`, both shipping
`nl`); with `--lang=<x>` they are plain strings in `<x>` with `language` `<x>`. The keys of `KEEP_KEYS` stay
untouched. `category` stays one value (D2): with `--lang=<x>` it is translated as a whole value, as today, so a Dutch
install follows "Informatie"; without `--lang` it keeps the seed's primary value.

## D8. External feeds

The news widget's RSS and Atom items (`FeedRefreshService`, `oc_launchpad_feed_cache`) are not announcements. They
are shown in the feed's own language, as published by the source, and are never maps. Announcements a seed or an
author writes for a website category (for example "zuiddrecht.nl") are ordinary announcements and translatable.
