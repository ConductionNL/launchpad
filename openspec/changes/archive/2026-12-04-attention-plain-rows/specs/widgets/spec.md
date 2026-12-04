## ADDED Requirements

### Requirement: REQ-ATT-PLAIN-001 An attention list can draw its rows as text
An attention widget with `content.layout: "list"` and `content.plainRows: true` SHALL draw each row's title in the main
text colour and its reason in the max-contrast colour, without underline, whatever colour the theme gives links.
Without `plainRows: true` the rows SHALL look as before.

#### Scenario: plain rows on
- GIVEN an attention placement with `layout: "list"` and `plainRows: true`
- WHEN it renders under a theme that colours and underlines every link
- THEN the titles are dark, the reasons grey, and nothing is underlined

#### Scenario: option left out
- GIVEN an attention placement without `plainRows`
- THEN the widget has no `attention-widget--plain-rows` class and renders as before

### Requirement: REQ-WDG-057 A placement can set its own header note
A placement's `content.headerNote` SHALL show right of the card title, where a widget's reported note (REQ-WDG-056)
shows. A note the widget reports SHALL take its place.

#### Scenario: configured note
- GIVEN a placement with `content.headerNote: "uit Dossiq en je agenda"` whose widget reports no note
- THEN the card head shows "uit Dossiq en je agenda" right of the title

#### Scenario: reported note wins
- GIVEN the same placement whose widget reports the note "3 open"
- THEN the card head shows "3 open"
