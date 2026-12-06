# today-mail-initials

## Why
Board LpToday (baarn) draws the Unread mail rows with a square grey tile holding the sender's initials; live drew the
server's round coloured letter avatars.

## What changes
- zuiddrecht seed, Today "Unread mail" placement: `content.itemIcon: "initials"` (nextcloud-vue#3089, CnNcWidgetWidget).
  Until the app's nextcloud-vue carries #3089 the key is ignored and the rows stay as they are.
