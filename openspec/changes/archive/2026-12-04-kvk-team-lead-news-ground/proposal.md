# Proposal: kvk-team-lead-news-ground

## Why
Board kvk/LpTeamLead draws "Nieuws van KVK" as a heading on the page ground with two
article cards under it, closing on the orange line. The seed placed an RSS `news` widget
with no feeds in a titled card, so compdiff flags the card chrome and border.

## What changes
Seed data only: the teamleider "Nieuws van KVK" placement becomes the `announcements` widget
in card display, one column, two items, on the page ground (`styleConfig.surface: ground`)
with an 18px title and "Alle berichten" in the header, as the registratie page already does
(#2912). thematiq #2450 draws announcement cards on the kvk highlight line.
