# Proposal: Rename the organisation in the stored demo texts

## Why
A demo can wear another organisation's house style (workspace-demo `./demo style <demo> <set>`). The logo, the
theming name and the weather follow the style, but the launchpad texts the seed stored keep the seed's fictional
organisation: in the Baarn style the intranet still reads "Work at Zuiddrecht", the news "Municipality of Zuiddrecht
starts shared car trial", a dashboard "Zuiddrecht intranet". The boards of that style name the organisation itself.

## What changes
- New command `occ launchpad:demo:rename <from> <to>`: replaces every occurrence of a name in the text columns a
  seed writes (dashboard names and descriptions, their translations and widget trees, widget titles, tile titles,
  text translations and contents, announcement titles, texts and text translations).
- Identifiers, links, users and groups are not touched. Names that would break a stored JSON or HTML text (quotes,
  backslashes, angle brackets) are refused.

## Impact
Generic: any demo, any pair of names. Nothing runs unless the command is called. No schema change.
