# The kvk KCC page's news lists the seeded announcements, as the board

## Why
Board kvk/Dashboard draws "Nieuws van KVK" as three rows: "Nieuwe werkinstructie UBO-opgave vanaf 1 december"
(Handelsregister · vandaag), "Storing Mijn KVK verholpen" (IT · gisteren) and "Kantoor Utrecht: balie zaterdag 5
december open" (Facilitair · vrijdag). The kcc seed placed a news feed widget with no feed URLs there, so the card
read "Nog geen nieuws" (report reports/kvk/20261202-0756). The three items are the seed's own announcements, which
the registratie and team pages already show.

## What changes
`data/demo-seed/kvk-boards.json`, kcc page: the "Nieuws van KVK" placement becomes the `announcements` widget with
`display: "compact"` (one row per item, title and "category · day") and `limit: 3`; header link and title icon stay.
Data only: AnnouncementsWidget's compact display already exists (REQ-ANN-010). No other demo seed changes.
