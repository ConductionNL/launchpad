# Design

Both variables carry the `--cn-` prefix because CnWidgetWrapper passes only those names from `styleConfig.cssVars`.
A margin (not padding) lets the offset be negative; -15px is the measured delta (40 vs 25), which leaves the
header gap of 11px untouched so the title row keeps its measured inset. The next compdiff run confirms it.
