# Announcements in more than one language

An announcement is a news item or a maintenance notice. Its title and its text can each have a value per language. Every other field has one value for every language: the category, the target groups, the kind, the dates and the switches.

## Writing

The announcement form shows the language switch above Title, as the widget window does:

- Each language is a button. The primary language is marked as such. Every other language shows how many of its two texts are filled in, for example "1 of 2".
- **Add language** adds a language from the same list as the dashboard's Languages tab.
- The **…** menu of the active language holds **Make primary** and **Remove language**. Removing asks for confirmation first.
- An empty field shows the primary language's text as a hint. The preview at the right follows the active language.

A new announcement starts in your own Nextcloud language. **Make primary** changes which language is the primary. No text changes language when you do that.

## Reading

Every reader sees the title and text in their Nextcloud language. Where a text has no value in that language, they see the primary language's text. Title and text fall back separately.

This holds for:

- the Announcements widget and an announcement opened from it;
- the notice banner, also on the first paint of the page;
- the notifications "New announcement in …" and "Please confirm you have read: …";
- the summary mail;
- Seen and confirmed on the Announcements tab, in the manager's language.

A public share, a kiosk screen and an embed show the language the page's dashboard is read in. That is the `?lang=` of the address, then the browser's language, then the dashboard's primary language.

News from an RSS or Atom feed is not an announcement. It shows in the feed's own language.

## Storage and API

- The `title` and `body` columns hold the primary language's value. Every existing reader of those columns keeps working.
- `text_translations` holds the whole language map of a field, but only when the field has more than the primary language.
- `language` is the primary language. The migration set it to the instance's default language on every announcement that existed before.
- `GET /api/announcements/manage`, create and update return `title` and `body` as a plain text or a `{language: text}` map, with `language` and `languages`.
- `POST` and `PUT` accept a plain text, which is the primary language's value, or a map. A map on any other field is refused with 400.
- Readers' endpoints return plain texts, the `language` shown and `isFallback`. They never return the other languages.

The demo seeds `zuiddrecht-boards` and `frankendesk-boards` write their announcements in English and Dutch. With `--lang` they write plain texts in that one language.
