# kvk registratie "Mijn werkvoorraad" as the board's plain list

## Why
Board kvk/LpStart draws "Mijn werkvoorraad" as four stacked rows: the coloured mark, a dark title and a grey meta
line ("HR-2026-0380 · termijn 3 december"), with "Dossiq" as the header link. The seed drew an underlined title over a
bare number, a separate due column, a pager and a "Toevoegen" button (coordinator fix list, reports 20261202-0756 and
20261202-1038).

## What changes
Configuration only, in the kvk-boards seed's `registratie` page, the same shape the KCC page lists got in
kvk-kcc-board-rows:
- `rowTitle: "plain"`, one column whose secondary line is `{identifier} · termijn {deadline|longdate}`;
- no due column (the row mark keeps the due state), `limit` 4, `pager: false`, `allowCreate: false`.

No code changes. Zuiddrecht and La Frankendesk seeds are untouched.
