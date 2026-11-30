# Delta: calendar-widget

## ADDED Requirements

### Requirement: An event with an address offers Join (REQ-CAL-021)

The events endpoint SHALL carry `url` on every normalised event: the event's `URL` property when it is an http or https
address, else null. In the `list` and `start` agenda layouts, an event with a `url` SHALL end its row with a Join button
(Deelnemen in Dutch), as the boards LpDemoDeLinden, LpDemoVanDerBerg, LpDemoDeBron and LpDemoGemeenteDuin draw it: 30 px
high, 10 px padding, 8 px radius, the primary colour, 13 px semibold text. The button SHALL open the address in a new
tab. An event without a `url` SHALL show no button.

#### Scenario: An online meeting shows Join

- **GIVEN** an event in the reader's calendar with `URL:https://cloud.example.nl/call/abc`
- **WHEN** a calendar card in the start or list layout shows that event
- **THEN** the row ends with a Join button that links to `https://cloud.example.nl/call/abc` in a new tab

#### Scenario: An event without an address shows no button

- **GIVEN** an event without a `URL` property, or with `URL:javascript:alert(1)`
- **WHEN** the calendar card shows that event
- **THEN** the event's `url` is null and its row has no Join button
