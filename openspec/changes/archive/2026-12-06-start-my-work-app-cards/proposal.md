# The zuiddrecht Start dashboard shows one count card per app under "My work"

## Why
Board LpStart (zuiddrecht, measured with `&ds=baarn`) draws four app cards under "Mijn werk / My work": dossiq,
pipelinq, decidiq and Tasks, each with its icon, a large count with its unit and a note line. Pieter's Start
dashboard (launchpad#3588) has the "My work" heading but no cards, so compdiff zuiddrecht-baarn 20261206-0053 reports
`card: dossiq` missing on live (one high flag).

## What changes
- zuiddrecht seed, Start dashboard: four `stat` placements (the shared CnStatWidget, already in the widget catalogue)
  in one row under "My work", 3 columns each: dossiq counts the open cases live (register dossiq, schema case, not
  final, not hidden, not a draft; hidden when dossiq is not installed); pipelinq, decidiq and Tasks show the board's
  demo figures as static values. Each card has the board's caption and note; dossiq's note in the error tone.
- The rows below (Calendar today, Continue where you were, From the organisation, All apps) move down three rows.
- Dutch strings for the new captions and notes in zuiddrecht-boards.nl.json.

## Impact
Seed data only; no code. Only the zuiddrecht seed's Start dashboard changes (Zuiddrecht and the Baarn style on it).
