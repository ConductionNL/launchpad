# The title widget can greet as its heading

## Why
A role start page (board kvk/Dashboard, also the greeting of kvk/LpStart) opens with the date line, then the greeting
as a 40px heading. Launchpad's title widget always shows the dashboard's name as the heading with the greeting on a line
under it, and a ground greeting header is converted into that title widget, so the KCC page showed "Dashboard" at 28px.

## What changes
- Title widget content `heading: 'greeting'` (generic, opt-in): the heading is the greeting for the time of day, the date
  line (`showDate`) sits above it, and a greeting subline is not repeated. 40px (`--lp-title-greeting-size`).
- Without the key nothing changes, and `titleContent` writes the key only when it is `greeting`, so stored titles and the
  edit form's output stay as they were (the form keeps the key when editing).
- kvk seed: the `kcc` page's first widget is the title widget with `heading: 'greeting'`, `subline: 'none'`.
