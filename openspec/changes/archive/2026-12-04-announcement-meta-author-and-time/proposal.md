# Proposal: announcement-meta-author-and-time

## Why
The kvk boards draw a meta line under every news item: on the cards "vandaag · Iris Brouwer" and
"gisteren 17:20 · servicedesk" (kvk/LpStart, kvk/LpTeamLead), in the compact list "IT · gisteren 17:20"
(kvk/Dashboard). The announcements widget shows only the day, names yesterday by its weekday, hides the meta line
under a card with a picture band, and the reader payload carries the author's uid but not a name.

## What changes
- Reader payload (`GET /api/announcements`, `GET /api/announcements/{uuid}`): `authorName`, the author's display name
  (null when the author is unset or the account is gone).
- AnnouncementsWidget `content.cardMetaAuthor` (default false = today): the card meta line reads "day · author" and
  shows under a card with a picture band too.
- AnnouncementsWidget `content.yesterdayWithTime` (default false = today): the day before today reads as the
  locale's own word for yesterday plus the time ("gisteren 17:20"), from Intl.RelativeTimeFormat, no catalogue entry.
- Demo seed announcements: `publishedAtTime` ("HH:MM") with optional `timezone` on a past day.
- kvk-boards seed: the three "Nieuws van KVK" placements set `yesterdayWithTime`, the two card placements
  `cardMetaAuthor`; the UBO item is written by Iris Brouwer, the IT item published yesterday 17:20 Amsterdam time.
  Other seeds and demos are untouched (both options default off).
