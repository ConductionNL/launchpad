# kvk KCC page list rows as the board draws them

## Why
Board kvk/Dashboard draws "Mijn werk" and "Vragen van het KCC" as stacked rows: a dark title, a grey meta line
("HR-2026-0412 · stap 4 van 5 · afspraak 11:00", "telefoon · 09:14 · Esmée Vos wacht op jou") and the coloured due
mark. The seed drew an underlined title over a bare number and a separate due column (coordinator fix list,
report 20261202-0756).

## What changes
Configuration only, in the kvk-boards seed's `kcc` page:
- both lists set `rowTitle: "plain"` (nextcloud-vue CnObjectListWidget: bold text title, 13px muted line);
- the due column goes; the row mark already carries the due state;
- the title's secondary line becomes the board's meta line, through CnDataTable's `secondary` template and
  `secondaryLabels` (ticket channel named in Dutch, the contact time through the `soon` format).

No code changes. Zuiddrecht and La Frankendesk seeds are untouched.
