# Design: kvk-team-lead-card-styles

| placement | cssVars |
| --- | --- |
| Termijnen in gevaar | `--cn-widget-accent-color: var(--kvk-basis-color-negative-border-default, var(--color-error))` |
| Team vandaag, Agenda | `--cn-widget-accent-width: 1px`, `--cn-widget-accent-color: var(--color-border)`, `--cn-widget-radius: 8px`, `--cn-widget-title-size: 18px` |
| Nieuws van KVK | `--cn-widget-title-size: 18px` |

The colour falls back to `--color-error` so the seed still reads under another set.
Until launchpad's lock carries a nextcloud-vue release with #2626 the values are stored and
ignored.
