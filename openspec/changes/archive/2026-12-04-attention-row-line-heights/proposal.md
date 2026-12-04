# Attention list rows take their line heights and reason wrapping from the placement

## Why
Board kvk/LpStart sets the "Vandaag eerst" rows at the browser's normal line height (15px title on ~18px lines, 13px
meta on ~16px lines) and lets the meta line wrap to a second line. Live inherits Nextcloud's 1.5 line height and cuts
the reason to one line with an ellipsis, so every row is taller or loses text, and the card is not the board's 420px.

## What changes
Generic, off by default: the attention widget's list layout reads three CSS variables a placement can set through
`styleConfig.cssVars`:
- `--cn-attention-title-line-height` (unset: inherited, as today)
- `--cn-attention-reason-line-height` (unset: inherited, as today)
- `--cn-attention-reason-white-space` (unset: `nowrap`, as today)

KvK config: the kvk-boards seed's registratie "Vandaag eerst" sets all three to `normal`. Other demos set nothing and
do not change.
