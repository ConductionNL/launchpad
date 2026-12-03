## ADDED Requirements

### Requirement: The kvk registratie team strip draws the board's nine badges

The kvk-boards seed SHALL configure "Team registratie Utrecht" to draw 38px initials badges for Sanne Verhoeven,
Yusuf Demir, Iris Brouwer, Marco Hendriks, Petra Kwakman, Thomas Akkerman, Noor El Idrissi, Lotte de Graaf and Ruud
Hofstede, in that order.

#### Scenario: Nine badges in order at 38px
- **GIVEN** the kvk-boards seed
- **THEN** the team strip's `order` names those nine uids in that order and its `limit` is nine
- **AND** its `--cn-people-avatars-size` is 38px
