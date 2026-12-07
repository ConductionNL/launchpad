# kvk registratie greeting at the board's inset

## Why
compdiff kvk-LpStart (report 20261202-1038) puts the greeting 8px left of the board (titleX 104 vs 112). The title
widget draws its text 8px in by default; the board's band text starts 16px further in, as on the teamleider page.

## What changes
Configuration only: the registratie title placement sets `inlineInset: 16` (TitleWidget `content.inlineInset`, the
option the teamleider page already uses). Other seeds untouched.
