# Design

`DemoSeedRename` runs one `UPDATE <table> SET <col> = REPLACE(<col>, :from, :to) WHERE <col> LIKE :pattern` per
column of `DemoSeedRename::COLUMNS`. `REPLACE` is available on MySQL/MariaDB, PostgreSQL, SQLite and Oracle. The
match is case sensitive (REPLACE is); the LIKE only narrows the rows.

JSON columns (`content`, `text_translations`, `widget_tree_json`) take the replacement in place: a name is accepted
only if it holds letters, digits, spaces and `. , ' ’ ( ) -`, so the replacement never needs JSON escaping and never
adds markup. At most 64 characters.

Alternative rejected: renaming in `launchpad:demo:load` (a `--rename` option). The style is switched on a running
demo after the seed ran, and loading the seed again resets first-run state and other per-user steps the demo set
after the load.

The workspace-demo `./demo style` step calls the command with the pairs in `styles/<set>/rename`.
