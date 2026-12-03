# Design
CnDataTable already reads `--cn-row-mark-overdue|soon|ok`; a placement's `styleConfig.cssVars` passes `--cn-*` names to
its wrapper, so the colour is scoped to the one card. Values are kvk tokens with the Nextcloud colour as fallback.
The grey "wacht op ondernemer" bar on Mijn werk is a case state, not a deadline; it is left for a later change.
