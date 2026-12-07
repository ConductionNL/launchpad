# kvk registratie "Snel naar" heading in petrol

## Why
Board kvk/LpStart draws "Snel naar" in petrol rgb(0, 82, 110) (`k-sect`); live it measured rgb(52, 52, 52). The seed
pointed the heading at `--color-primary-element`, which the kvk token set does not make petrol.

## What changes
KvK config only: the kvk-boards seed's "Snel naar" section heading sets `--cn-widget-section-heading-color` to
`var(--kvk-basis-color-accent-1-color-default, var(--color-primary-element))`, the token the other kvk seed entries use
for petrol. No code change.
