## ADDED Requirements

### Requirement: A title can size its figures' note lines

The title widget SHALL accept `content.figureNoteSize`, a number of pixels from 8 to 24. When it is set and the title
draws figures, the note line under each figure's caption SHALL use that font size and the caption SHALL keep the
library's size. When it is left out, out of range or not a number, the title SHALL render exactly as before.

#### Scenario: A team lead band with smaller notes
- **GIVEN** a title placement with figures and `"figureNoteSize": 12`
- **WHEN** the start page renders
- **THEN** each figure's note line is 12px and its caption keeps its size

#### Scenario: A placement without the option
- **GIVEN** a title placement with figures and no `figureNoteSize`
- **WHEN** the start page renders
- **THEN** no note-size class or variable is set and the notes keep the library's size
