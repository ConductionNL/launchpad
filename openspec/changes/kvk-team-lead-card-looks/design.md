# Design: kvk-team-lead-card-looks

| widget | cssVars |
|---|---|
| Termijnen in gevaar | `--cn-widget-accent-color: var(--kvk-basis-color-negative-border-default, var(--color-error))` |
| Team vandaag, Agenda | `--cn-widget-accent-width: 1px`, `--cn-widget-accent-color: var(--color-border)`, `--cn-widget-radius: 8px`, `--cn-widget-title-size: 18px` |

Colours are tokens (the board's #bc3f38 is the kvk set's negative border,
#d9d9d9 its hairline). The seed loader passes `styleConfig` to the placement
unchanged (PlacementPayloadHydrator::applyBlobs).
