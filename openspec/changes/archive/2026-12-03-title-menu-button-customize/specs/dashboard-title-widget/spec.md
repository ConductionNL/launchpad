## ADDED Requirements

### Requirement: The title widget chooses how the page's More button reads
The title widget's `content.menuButton` SHALL choose the label and icon of the button that opens the page's More menu:
`more` (default) shows dots and "More", `customize` shows a pencil and "Customize widgets". The menu it opens and its
permission rules SHALL be the same for both. An unknown value SHALL read as `more`.

#### Scenario: Default
- GIVEN a dashboard whose title widget has no `menuButton`
- WHEN the page renders
- THEN the More button shows dots and reads "More"

#### Scenario: Customize
- GIVEN a dashboard whose title widget has `content.menuButton: "customize"`
- WHEN the page renders
- THEN the More button shows a pencil and reads "Customize widgets" ("Widgets aanpassen" in Dutch)
- AND clicking it opens the same More menu

#### Scenario: An edit keeps the option
- GIVEN a title widget with `menuButton: "customize"`
- WHEN its content is normalised for an edit
- THEN `menuButton` is kept
