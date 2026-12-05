# Proposal: A configured kind chip on the title, and the department dashboard's header of board LpDepartment

## Why
Board LpDepartment (Zuiddrecht, and Baarn through its house style) opens the Permits team dashboard with its name, then
one line: a chip "Department dashboard · shared by Marieke Jansen" and the rights and last change beside it. The live
page drew the greeting with the date and week instead (the seed placed no title, so the default greeting title was
added), 24px lower and without the chip. The title widget can draw a kind chip in description mode, but only the
computed kind (personal, group, shared), which cannot say "Department dashboard" or who shared it.

## What changes
- The title widget's content may carry `kindText`: in description mode that text is the kind chip instead of the
  computed kind. Blank or absent keeps today's chip. It is a reader text (translatable path `kindText`).
- The zuiddrecht seed's Permits team dashboard places its title in description mode with `kindText`
  "Department dashboard · shared by Marieke Jansen"; its description becomes a short line about the team's page (the
  chip now says whose dashboard it is). Everything else moves down the title's two rows, unchanged.

## Impact
Generic and opt-in by content: no dashboard without `kindText` changes. Only the zuiddrecht seed (board LpDepartment,
measured by both the zuiddrecht and baarn styles) sets it.
