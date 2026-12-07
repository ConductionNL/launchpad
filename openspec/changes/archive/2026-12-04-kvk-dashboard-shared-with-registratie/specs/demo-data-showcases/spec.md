## ADDED Requirements

### Requirement: The kvk KCC page is reachable for the registratie colleague its board shows
The kvk-boards seed's kcc page (board kvk/Dashboard) MUST be a page of esmee.vos shared with group kvk-kcc (add_only) and
with sanne.verhoeven (view_only), and MUST stay the start page of esmee.vos and bas.wolters.

#### Scenario: Sanne opens the KCC page
- GIVEN the kvk-boards seed is loaded
- WHEN sanne.verhoeven opens /apps/launchpad/demo-kcc
- THEN the KCC page renders with her own cases and tickets
- AND her start page is still "Vandaag"
