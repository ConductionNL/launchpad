## ADDED Requirements

### Requirement: A card can show only the first sentence of its lede

An announcements placement with `display` `cards` and `content.ledeFirstSentence` `true` SHALL show on each card only
the first sentence of the announcement's body. Without it a card SHALL show the whole body, as before.

#### Scenario: First sentence only

- **GIVEN** a cards placement with `ledeFirstSentence` `true` and an announcement whose body is "Extra afspraken voor starters. Wie wil meedraaien meldt zich."
- **WHEN** the widget renders
- **THEN** the card's lede reads "Extra afspraken voor starters."

#### Scenario: Default unchanged

- **GIVEN** a cards placement without `ledeFirstSentence`
- **WHEN** the widget renders
- **THEN** the card's lede is the whole body
