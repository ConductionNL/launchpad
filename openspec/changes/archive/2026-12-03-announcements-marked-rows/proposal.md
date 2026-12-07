# Proposal: announcements-marked-rows

## Why
Board kvk/Dashboard draws every row of "Nieuws van KVK" like the other cards on that page: a straight 4px orange bar,
a one-line title with an ellipsis and a grey meta line. The compact announcements list has no bar and wraps its titles,
so the card reads differently from Mail and Recente bestanden (nextcloud-vue `itemLayout: 'marked'`, #2697).

## What changes
- AnnouncementsWidget, compact display: placement option `content.itemLayout: 'marked'` draws a straight 4px bar
  before each row (colour `--announcements-row-mark-color`, else the primary colour), keeps the title on one line with
  an ellipsis (weight 500) and rows 12px apart vertically with a 12px gap to the bar. Default (no option) unchanged.
- kvk-boards seed: the three "Nieuws van KVK" placements set `itemLayout: 'marked'` and the mark colour to the kvk
  accent-2 (orange) token with the primary colour as fallback.

Generic: any compact announcements list can use it. KvK configures it in its seed only.
