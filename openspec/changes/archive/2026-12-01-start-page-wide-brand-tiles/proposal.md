# The start page's brand tiles are two columns wide, and no apps bar closes it

## Why

Ruben (30 Nov 2026): on the default "Vandaag" start page the Conduction, Sendent and Nextcloud tiles are too small
beside the welcome banner, and the "My apps" bar at the bottom repeats the app menu. The tiles become twice as wide,
the greeting banner gives up the room in the same row, and the apps bar goes.

## What changes

- The seeded start page (`StartPageWidgetSeeds`): the welcome banner takes four columns instead of seven, the three
  brand tiles take two columns each (columns 4, 6 and 8), the weather keeps columns 10 and 11. The row stays three
  grid rows high (52 + 16 px grid). The "My apps" heading and its app tiles are no longer seeded.
- The repair step `ArrangeStartPageTop` brings existing start pages along: a banner still seven columns wide (two or
  three rows high) becomes four columns, the brand tiles still in their seeded places become two columns each in the
  freed columns, and the row grows to three rows when it was two. What someone moved or resized stays. Existing
  "My apps" tiles on existing start pages are left alone: they may have been changed by the organisation.
- Board `LpToday` in design-system main follows in the same go.

Nothing here is specific to an organisation: it is launchpad's shipped default.
