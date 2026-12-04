## ADDED Requirements

### Requirement: The kvk KCC page lists the seeded announcements as its news
The kvk-boards seed's kcc page (board kvk/Dashboard) MUST place "Nieuws van KVK" as the `announcements` widget with
`display: "compact"` and a limit equal to the number of seeded announcements, so the card lists them as rows of title
and "category · day".

#### Scenario: Sanne opens the KCC dashboard
- GIVEN the kvk-boards seed is loaded
- WHEN sanne.verhoeven opens the dashboard "Dashboard"
- THEN "Nieuws van KVK" lists three rows: Handelsregister, IT and Facilitair items, newest first
- AND the card does not read "Nog geen nieuws"
