# kvk Dashboard row bars in the board's colours

## Why
On the kvk Dashboard board, "Mijn werk" draws an overdue case with a red bar (#bc3f38) and a case due soon orange
(#f56600); "Vragen van het KCC" draws its urgent question orange (#f56600). Live they took the theme's
`--color-error` (bright red) and `--color-warning` (dark orange).

## What changes
Configuration only. The kvk seed sets CnDataTable's existing row-mark variables on the two placements of the `kcc`
dashboard: Mijn werk `--cn-row-mark-overdue` = kvk negative, `--cn-row-mark-soon` = kvk warning; Vragen van het KCC
`--cn-row-mark-overdue` and `--cn-row-mark-soon` = kvk warning. No code changes; other demos unaffected.
