# kvk registratie start page on the KVK grey ground

## Why
Board kvk/LpStart draws the page below the band on KVK grey (#efefef, rgb 239), as kvk/Dashboard does. The seed left
the registratie page on the white default, so the page and the watermark differ from the board (coordinator fix list,
report 20261202-1038).

## What changes
Configuration only: the kvk-boards seed's `registratie` dashboard sets `themeBackgroundColor: "#efefef"`, the existing
per-dashboard look the `kcc` page already uses. No code changes; other seeds untouched.
