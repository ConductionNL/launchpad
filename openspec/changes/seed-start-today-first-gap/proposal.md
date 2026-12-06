# Seed: Start's "Today first" rows sit where board LpStart puts them

## Why
compdiff (zuiddrecht style=baarn, run 47640850667) measures the gap between the "Today first" title and its first row
at 42px; board LpStart draws 30. The board's head keeps 12px below it (8px margin + 4px gap), the first row's own rule
and 14px padding follow, and the 18px title sits on a 1.2 line. The Start dashboard's custom CSS added a 14px head
gap, 6px list padding and a 27px title line.

## What changes
Only the zuiddrecht demo seed's Start dashboard custom CSS: head padding-bottom 12px, list padding-top 0, title
line-height 1.2, card content padding-top 11px (keeps the title where it was). No code change.
