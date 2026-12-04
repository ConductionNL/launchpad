# kvk-team-lead-presence-dots

## ADDED Requirements

### Requirement: The kvk team lead team card marks presence with a coloured dot
The kvk teamleider "Team vandaag" placement MUST set `statusMarker: "dot"`, `statusIcons: false` and `statusTones` with
"Thuis" as info and "away" as muted.

#### Scenario: Presence look
- GIVEN the kvk example set with Sanne Aanwezig, Petra Thuis and Thomas Verlof
- WHEN Ruud opens the team lead start page
- THEN Aanwezig shows a green dot, Thuis a petrol dot without emoji and Verlof a grey dot
