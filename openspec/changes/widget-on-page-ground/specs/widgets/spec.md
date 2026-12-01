## ADDED Requirements

### Requirement: REQ-WDG-055 A widget can lie on the page ground

A placement whose `styleConfig.surface` is `ground` SHALL render without card frame, background and body padding,
with its title kept and starting at the widget's edge.

#### Scenario: A news widget on the ground
- **GIVEN** an announcements placement with `customTitle` "Nieuws" and `styleConfig.surface` "ground"
- **WHEN** the dashboard renders
- **THEN** the widget shows the title "Nieuws" without a card border or background around it

#### Scenario: Without the option
- **GIVEN** a placement without `styleConfig.surface`
- **THEN** it renders as a card, as before
