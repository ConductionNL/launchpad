# Design

- Mijn werk: `"secondary": "{identifier} · termijn {deadline|longdate}"`. An empty deadline takes its separator with
  it (`joinTemplateParts`). The board's "stap 4 van 5" and the action pill ("Inschrijven") need a short action label
  and a step count on the case record; the dossiq case carries neither as a field today, so they stay open (NOTE KH).
- Vragen van het KCC: `"secondary": "{channel} · {occurredAt|soon} · {handoverNote}"` with `secondaryLabels.channel`
  (phone telefoon, email mail, chat, counter balie, letter brief). `soon` writes a time today ("09:14") and
  "gisteren" for yesterday, as the board does.
- English: the new Dutch strings get their entries in kvk-boards.en.json.
