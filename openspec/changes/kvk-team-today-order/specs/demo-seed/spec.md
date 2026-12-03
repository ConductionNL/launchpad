## ADDED Requirements

### Requirement: Team vandaag lists team registratie in the board's order

The kvk-boards seed SHALL configure Team vandaag to show Sanne Verhoeven, Yusuf Demir, Iris Brouwer, Petra Kwakman,
Lotte de Graaf, Noor El Idrissi and Thomas Akkerman, in that order, each with their organisation line and status.

#### Scenario: Seven in order
- **GIVEN** the kvk-boards seed
- **THEN** Team vandaag's `order` names those seven uids in that order and its `limit` is seven
- **AND** its `showFields` are organisation and status
