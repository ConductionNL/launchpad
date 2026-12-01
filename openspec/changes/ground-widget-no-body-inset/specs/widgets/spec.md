## MODIFIED Requirements

### Requirement: REQ-WDG-055 A widget can lie on the page ground

A placement whose `styleConfig.surface` is `ground` SHALL render without card frame, background and body padding,
with its title kept and starting at the widget's edge. Outside edit mode no look (including the board look) SHALL
add an inline body inset to it.

#### Scenario: A news widget on the ground
- **GIVEN** an announcements placement with `customTitle` "Nieuws" and `styleConfig.surface` "ground"
- **WHEN** the dashboard renders
- **THEN** the widget shows the title "Nieuws" without a card border or background around it

#### Scenario: Cards on the ground span the column on the board look
- **GIVEN** an announcements placement in `display: 'cards'` with `styleConfig.surface` "ground" on a dashboard with the board look
- **WHEN** the dashboard renders outside edit mode
- **THEN** its article cards start at the widget's left edge and end at its right edge

#### Scenario: A links widget on the ground
- **GIVEN** a links placement with `styleConfig.surface` "ground"
- **WHEN** the dashboard renders
- **THEN** its link cards start at the widget's left edge, under the title, and end at its right edge (no inset of the
  links widget's own)

#### Scenario: Without the option
- **GIVEN** a placement without `styleConfig.surface`
- **THEN** it renders as a card, as before
