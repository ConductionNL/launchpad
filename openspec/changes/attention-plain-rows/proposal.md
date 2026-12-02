# An attention list can read as text, and a placement can set its own header note

## Why
Board kvk/LpStart draws "Vandaag eerst" as ruled rows with dark titles, a grey meta line and no underline, and puts
"uit Dossiq en je agenda" right of the card title. Live, each row is a link, so thematiq's nldesign sheets (which colour
and underline every link with `!important`) paint the title and the reason link blue and underlined. The card head has
no way to show a fixed note: only a widget that reports one (the people widget's "9 of 11 present") gets it.

## What changes
- AttentionWidget `content.plainRows: true` (layout `list` only): the row's title takes the main text colour, the reason
  the grey max-contrast colour, neither is underlined, in every theme. Colours are settable through
  `--launchpad-attention-title-color`, `--launchpad-attention-reason-color` and `--launchpad-attention-title-weight`.
- WidgetWrapper `content.headerNote`: a fixed note right of the title when the widget reports none (REQ-WDG-056 keeps
  priority). Translatable like every widget text.
- `data/demo-seed/kvk-boards.json`, dashboard `registratie`: "Vandaag eerst" sets `plainRows: true` and
  `headerNote: "uit Dossiq en je agenda"` (English: "from Dossiq and your calendar").

Left out, nothing changes: Zuiddrecht (columns layout), La Frankendesk and every other dashboard keep today's look.
