# Design: title-figure-note-size

The figures are CnHeaderWidget tiles, each a CnStatWidget whose caption and note are both `.cn-kpi-card__caption-line`;
only the note carries `.cn-stat-widget__note`. nextcloud-vue fixes the caption-line size at 13px in several rules, so a
variable on the library side would need a release. Launchpad scopes one rule to an opt-in class instead
(`.lp-title-widget--figure-note-size .lp-title-widget__figures :deep(.cn-stat-widget__note)`), which outranks the
library's single-class rules. The value goes through a custom property set inline, like `content.blockOffset`.
Out-of-range, empty, boolean or non-numeric values are ignored, and a title without figures sets nothing.
