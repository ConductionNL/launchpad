# Design: title-date-line-parts

- Named by what they do, not by demo: `dateLineContext` is any text, `dateLineWeek` the ISO week.
- The existing `showWeek` is not reused: it defaults to on and belongs to the greeting subline, so
  honouring it in the heading's date line would add a week to every greeting heading that never set it.
- The parts only follow a date; with `showDate` off there is no date line at all.
- `titleContent` keeps both keys, so an edit in the form does not drop them.
- The board's counted second lines ("+3 sinds vrijdag", "2 al over tijd") need a counted note, which
  the stat widget does not have; the seed uses notes that are true by definition until it does.
