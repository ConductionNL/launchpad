# Design
CnDataTable's row mark reads `--cn-row-mark-overdue` / `--cn-row-mark-soon` / `--cn-row-mark-ok` (nextcloud-vue
table.css), and a placement's styleConfig.cssVars passes `--cn-*` names. The values are
`var(--kvk-basis-color-negative-bg-default, var(--color-error))` and
`var(--kvk-basis-color-warning-bg-default, var(--color-warning))`, as on the kvk Dashboard, so a theme without the kvk
tokens keeps the default colours. The petrol "ok" mark already follows --color-primary-element.
