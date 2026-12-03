# The title widget can make the page's More button read "Customize widgets"

## Why
Board kvk/Dashboard (the Nextcloud dashboard look) ends the greeting row with a bordered "Widgets aanpassen" button with a
pencil, where launchpad draws its "Meer" button. The comparison counts the missing button and the extra "Meer" as two
medium flags. Other demos keep "Meer".

## What changes
- A new title widget option `content.menuButton`: `"more"` (default, today's dots and "More") or `"customize"` (a pencil
  and "Customize widgets", nl "Widgets aanpassen"). It only relabels the button; the menu it opens is the same, with the
  same permission rules.
- `titleContent` keeps a non-default `menuButton` through an edit.
- The kvk story's KCC page (`data/demo-seed/kvk-boards.json`, key `kcc`) sets `"menuButton": "customize"`.
- The new string is translated in every required locale.

## Not in this change
The button's look on the kvk set (border, white ground, 15px 500): thematiq's kvk token overrides style
`.lp-more-menu__trigger--customize`. Without that, the button keeps launchpad's secondary look.
