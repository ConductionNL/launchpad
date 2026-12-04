## ADDED Requirements

### Requirement: The attention widget can draw ruled rows with a when column
The attention widget MUST, with `content.layout` set to `list`, draw each item as one link row holding a when
column, the title over the reason, and a chevron, and MUST NOT draw the app chip, the action button or the row filter.
With `content.whenField` set and a per-record item, the when column MUST show that record field's date: the time when
it falls today and has one, "today" when it falls today without one, otherwise day and month. Otherwise the column
MUST stay empty. Without `layout: "list"` the widget MUST draw as before.

#### Scenario: a case due today at eleven
- GIVEN an attention widget with `layout: "list"`, `itemCards: true`, `whenField: "deadline"`
- AND a listed case whose deadline is today 11:00
- WHEN the widget renders
- THEN its row starts with "11:00" and the whole row links to the case

#### Scenario: a widget without the option
- GIVEN an attention widget without `layout`
- WHEN it renders
- THEN each item shows its app chip and action button as before
