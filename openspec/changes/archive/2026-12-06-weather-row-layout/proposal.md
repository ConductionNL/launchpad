# A weather placement can draw its reading as one row

## Why
Board LpToday (zuiddrecht, also with `&ds=baarn`) draws the weather card as one row: a 44px condition icon at the start, then the place (13px, grey) over the temperature (28px 700) and the condition (14px) on one line, left-aligned on the card. The weather widget only draws a centred column (place in bold, a 48px icon beside temperature over condition).

## What changes
Weather placement option `content.layout: "row"` (default absent = today's centred column). The icon takes `--lp-weather-icon-color` (default the warning colour, the board's sun). The zuiddrecht seed sets it on Today's weather placement only.
