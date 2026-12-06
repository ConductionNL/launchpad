# Design

The compact field mirrors the board markup: `form[role=search]` holding a clipped label, a 16px Magnify icon at 10px from
the left, centred vertically, and an `input[type=search]` with padding `0 10px 0 34px` and a 1px
`--color-border-maxcontrast` border. The input reuses `onQuery`, so debounce and results stay one code path. The id of
the label/input pair is generated per instance, so two wiki placements on one page do not share it.

Decision: a native input instead of NcTextField with its icon slot, because NcTextField always reserves room for its
floating label and draws its own 2px focus border, which the board does not have.
