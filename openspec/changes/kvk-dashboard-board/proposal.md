# The kvk story's KCC page follows the board kvk/Dashboard

## Why

Ruben (1 Dec 2026, lane KD extension): the kvk role pages must match their boards pixel for pixel. The KCC page of the
seed `kvk-boards` stands for the board kvk/Dashboard (design-system main, screens-src/kvk/Dashboard.dc.html), but its
first row showed two ticket lists ("Mijn vragen", "Nieuwe vragen") where the board shows the reader's cases ("Mijn werk",
link "Werkvoorraad") beside "Vragen van het KCC". The compare report of 1 Dec 06:30 UTC flagged it high ("no Dossiq or
Pipelinq widget").

## What changes

- Data only, the `kcc` block of `data/demo-seed/kvk-boards.json`: the board's six widgets in its order, a third wide
  each: Mijn werk (Dossiq cases of the reader, by deadline, link Werkvoorraad), Vragen van het KCC (Pipelinq tickets of
  the reader), Agenda; then Nieuws van KVK, Mail, Recente bestanden. "Nieuwe vragen" goes.
- English strings for the new titles in `kvk-boards.en.json`.
- The seeded news announcements also target `kvk-kcc`, so "Nieuws van KVK" is not empty on the KCC page.

No PHP or JS changes; the story's names live in its data file only.
