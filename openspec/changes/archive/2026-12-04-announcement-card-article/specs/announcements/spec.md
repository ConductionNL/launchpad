## ADDED Requirements

### Requirement: A news card is a framed article with its title as the control

In `display: 'cards'` the announcements widget SHALL draw each item as an `<article>` whose title is the only button;
a click anywhere on the card SHALL open the item, and in preview mode nothing opens.

#### Scenario: A reader opens a news card

- **GIVEN** an announcements widget with `display: 'cards'`
- **WHEN** the reader clicks the card or tabs to its title and presses Enter
- **THEN** the item opens in the announcement view
- **AND** the card's category chip is part of the card, not of a button's name
