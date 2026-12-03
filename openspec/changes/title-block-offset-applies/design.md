# Design
The fix keeps the offset's existing contract (pad the other end twice the offset) and only stops a later rule from
discarding it. -15 is computed from the report: the 1.2 summary line shrinks the centred block by 3.4px (title +1.7px),
so 148.7 + 1.7 - 15 = 135.4 against the board's 135. The team lead page's -3.5 starts applying too (titleY 140.2 to
about 136.7 against 135), which moves it toward its board.
The figure number rule is scoped under an opt-in class so tiles of every other title keep the library's number style;
the face comes from a `--cn-*` variable because only those pass `styleConfig.cssVars`.
