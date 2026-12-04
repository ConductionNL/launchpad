# Proposal: announcement-cards-without-media

## Why
The announcements widget's `display: 'cards'` always opens each card with a 150px picture band holding the category
chip (board kvk/LpStart). Board kvk/LpTeamLead draws the same news as plain article cards: chip, title, lede and a
grey publish line in the body, no picture band. compdiff (kvk-demo run 46646216698) reports both of its news cards
missing on live (board 392x179 and 392x138; live cards are ~150px taller).

## What changes
- AnnouncementsWidget: `content.cardMedia` (boolean, default true = today's cards). With `false` a card has no picture
  band; the category chip sits at the top of the body and the publish day under the lede (13px, max-contrast colour).
- kvk-boards seed, teamleider "Nieuws van KVK": `cardMedia: false`. Registratie and other demos untouched.
