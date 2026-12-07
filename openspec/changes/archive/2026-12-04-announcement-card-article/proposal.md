# Proposal: announcement-card-article

## Why
The announcements widget's `display: 'cards'` draws each item as one big `<button>`. A button is a control, so the
pixel measure (design-system compdiff) never sees the framed card or the category chip in it: board kvk/LpTeamLead
reports both news cards and the chips "Handelsregister" and "Facilitair" as missing on live (kvk-demo run
46654071029). Screen readers also read the whole card (chip, title, lede, date) as one button name.

## What changes
Each card is an `<article>` (same classes, same look). The title is the card's one `<button>`; its `::after` covers
the card, so a click anywhere still opens the item, and the article's own click does the same. Preview mode disables
the title button and the article click. No option: the look is unchanged for every demo.
