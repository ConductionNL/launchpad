---
kind: code
---

## Why

compdiff on the La Frankendesk demo (ConductionNL/frankendesk, board frankendesk-LpToday) pairs few of the
board's cards with the live start page: the live page is a 12-column dashboard of other cards (weather,
clock, mail, work packages, wiki, people, three heading bands), while the board draws a greeting band with
four figures, then three rows of cards and a row of eight app tiles.

## What changes

`data/demo-seed/frankendesk-boards.json`, dashboard `today` (board LpToday), now on 48 columns:
- a `title` band (greeting, date, four figures from Dossiq and Pipelinq, a summary line)
- Vandaag eerst (`attention`, 18 of 48, as the board's 1.2fr), Agenda (`calendar`), Element (`links`, the
  rooms, to /element/), each with its header link
- Mijn zaken (`assigned-cases`), Klantvragen (`object-list` on pipelinq tickets), Documenten (`recent-work`)
- the heading Je werkplek and eight app tiles
- Nieuws van het bureau (`announcements`, 2 of 3) and Team werkplekken (`people`, the unit)

`frankendesk-boards.nl.json` gains the Dutch for the new texts and drops the ones no longer used.

Configuration only: no PHP or Vue changes, the kvk and zuiddrecht seeds are untouched.
