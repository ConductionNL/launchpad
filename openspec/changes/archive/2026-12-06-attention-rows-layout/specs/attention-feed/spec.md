## ADDED Requirements

### Requirement: The attention widget can draw ruled rows with the app and the action at the end
The attention widget MUST, with `content.layout` set to `rows`, draw each item as one row holding a severity mark as
tall as the row's text, the title over the reason, the app chip and the action, in that order, with a rule between
rows and no row filter. Without `layout: "rows"` the widget MUST draw as before.

#### Scenario: Today first on the start page
- GIVEN an attention widget with `layout: "rows"` and two items
- WHEN the widget renders
- THEN each row shows the mark, the title and reason, the app chip and the action button on one line
- AND no filter field is drawn

#### Scenario: a widget without the option
- GIVEN an attention widget with `layout: "columns"`
- WHEN it renders
- THEN no severity mark span is drawn and the columns layout is unchanged
