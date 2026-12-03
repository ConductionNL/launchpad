# Design
`fitWidth: true` forces nextcloud-vue CnObjectListWidget's stage 1 and never steps to the fixed equal-share layout.
Not covered here (no field on the case row): the board's "stap x van y" (step position is computed for the case header,
not stored) and the grey row bar for a case waiting on the company (rowMark reads a date only). Both need a generic
nextcloud-vue option first.
