# The kvk team lead figure reads the processing time to one decimal

## Why
Board kvk/LpTeamLead shows "3,4 werkdagen doorlooptijd". The figure reads Dossiq's `summary.avgDays`, a whole number,
so the live page shows 3,0 (measurement 20261203-0813) although the kvk cases average 3,41.

## What changes
Configuration only: in `data/demo-seed/kvk-boards.json` the figure's `valueField` becomes `summary.avgDaysDecimal`,
the one-decimal average Dossiq adds in dossiq#7949 (OpenSpec `lead-time-summary-decimal`). Other boards keep
`summary.avgDays`; Zuiddrecht, La Frankendesk and voorbeeldzaken do not change. Needs a Dossiq build with #7949; an older
Dossiq has no such field and the figure hides (`hideWhenUnavailable`).
