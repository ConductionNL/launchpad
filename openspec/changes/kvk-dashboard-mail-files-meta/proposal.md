# kvk Dashboard Mail and Recente bestanden meta lines

## Why
Board kvk/Dashboard writes each mail as "sender: subject" on one line with a grey line saying when it came in
("vandaag 08:52", "gisteren"), and each recent file with how long ago it was used ("20 minuten geleden"). Live the mail
card draws sender and subject on two lines without a time (a taller card), and the files have no meta line.

## What changes
KvK config only: the kvk-boards seed's KCC Dashboard sets nextcloud-vue's generic item templates (nextcloud-vue #2753):
Mail `itemTitle: ["{title}: {subtitle}", "{title}"]`, `itemMeta: "{since|relative:time-today}"`; Recente bestanden
`itemMeta: "{since|ago}"`. Inert until launchpad's lock carries a nextcloud-vue build with #2753 (older builds ignore
unknown content keys). No code change; other sets unchanged.

Also: the Mijn werk placement sets `showUnreadRows: false`, so its rows lose the unread dot before the case title the
board does not draw (an existing nextcloud-vue option). Mail sets `itemSort: "newest"` (nextcloud-vue follow-up) so the
newest message is on top, as the board.
