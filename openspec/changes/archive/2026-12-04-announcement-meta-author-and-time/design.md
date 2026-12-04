# Design
- The author name is resolved server-side (IUserManager::getDisplayName) in the reader payload, so a reader needs no
  user lookup rights. The manage payload is unchanged.
- "gisteren" comes from Intl.RelativeTimeFormat(locale, { numeric: 'auto' }), so every locale gets its own word
  without a new l10n key; the time from toLocaleTimeString(locale, { hour: '2-digit', minute: '2-digit' }).
- `publishedAtTime` applies only to a past day: a later time today would make the item unpublished yet. The moment is
  converted to the server zone before it is stored, because the table keeps the wall time without a zone.
- The board's bylines "servicedesk" and "kantoor Utrecht" are not accounts; those items show their author's name
  (Ruud Hofstede). A free-text byline field would need a column and a form field; not built until a board needs it.
