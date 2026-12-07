# An attention list's "when" column is readable on Nextcloud 34

## Why
Live check of kvk/LpStart (sanne.verhoeven, registratie "Vandaag eerst", Nextcloud 34.0.6): the "when" column of an
urgent row ("vandaag") drew in rgb(255, 231, 231) and of a soon row ("5 dec") in rgb(255, 238, 197) on a white card,
a contrast of about 1.1:1. The widget paints that column with `--color-error` / `--color-warning`, which Nextcloud 34
defines as pale backgrounds (#FFE7E7, #FFEEC5); the text colours are `--color-error-text` (#8A0000) and
`--color-warning-text` (#664700). The calendar widget's failure note had the same mistake with `--color-warning`.

## What changes
- AttentionWidget: the error and warning rows' "when" column use `--color-error-text` and `--color-warning-text`.
- CalendarWidget: the failure note uses `--color-warning-text`.

Generic, no configuration: every dashboard with an attention list in the list layout (kvk, Zuiddrecht, La Frankendesk)
gets readable dates; nothing else changes.
