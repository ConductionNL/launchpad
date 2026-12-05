# kvk Dashboard Mijn werk title takes the spare width

## Why
Board kvk/Dashboard gives Mijn werk's case title about 245px ("Inschrijving eenmanszaak, Bakke...") beside the action
pill. Live the table overflowed its 392px card, nextcloud-vue's width fit stepped to its last stage (a fixed layout with
equal columns), and the title was cut at about 140px with empty space before the pill.

## What changes
KvK config only: the kvk-boards seed's Mijn werk placement sets nextcloud-vue's existing `content.fitWidth: true`, so
the table stays at fit stage 1: the title column takes the width the pill leaves and is cut with an ellipsis, the pill
keeps its one line. No code change; other sets unchanged.
