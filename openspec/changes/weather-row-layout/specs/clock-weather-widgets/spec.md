## ADDED Requirements

### Requirement: A weather placement can draw its reading as one row
A weather placement with `content.layout: "row"` MUST draw the condition icon at the start of the card and, beside it, the place above the temperature and the condition on one line. Without the option the reading MUST keep the centred column.

#### Scenario: Weather on the Today page
- GIVEN the weather placement on Today has `layout: "row"`
- WHEN the reading for Zuiddrecht is -1 °C, clear
- THEN the sun icon stands at the start of the card
- AND "Zuiddrecht" stands above "-1 °C" with "Clear" on the same line

#### Scenario: Default
- GIVEN a weather placement without `layout`
- THEN the reading is the centred column
