# Design

- The ground frame fix is CSS only and scoped to `.launchpad-widget--ground:not(.launchpad-widget--editing)` inside
  `.cn-look-board`, the same scope as the existing ground padding rule. Edit mode keeps the card so a widget stays
  findable while arranging.
- `inlineInset` keeps its 0..64 validation in TitleWidget; the page stylesheet now reads the variable instead of
  overriding it. The default stays 0 on a page (the stylesheet's `padding: 0`), so every title without the option is
  unchanged.
- `figureLinesOneLine` is a class on the title root with a `:deep` rule on the library's `.cn-kpi-card__caption-line`;
  no library change needed. The minimum tile width comes from the library's existing `--cn-header-figure-min-width`,
  set through the placement's `styleConfig.cssVars`.
- The fifth figure counts Pipelinq appointment bookings starting today. The kvk example set has no bookings yet:
  KH seeds them (board: 9 today).
