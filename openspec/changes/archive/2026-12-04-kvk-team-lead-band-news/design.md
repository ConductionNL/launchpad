# Design

- The ground frame fix is CSS only and scoped to `.launchpad-widget--ground:not(.launchpad-widget--editing)` inside
  `.cn-look-board`, the same scope as the existing ground padding rule. Edit mode keeps the card so a widget stays
  findable while arranging.
- The inset itself is development's `kvk-registratie-greeting-inset` rule (inset minus the cell's 8px margin);
  this change only sets it to 16 on the team lead page.
- `figureLinesOneLine` is a class on the title root with a `:deep` rule on the library's `.cn-kpi-card__caption-line`;
  no library change needed. The minimum tile width comes from the library's existing `--cn-header-figure-min-width`,
  set through the placement's `styleConfig.cssVars`.
- The fifth figure counts Pipelinq appointment bookings starting today. The kvk example set has no bookings yet:
  KH seeds them (board: 9 today).
