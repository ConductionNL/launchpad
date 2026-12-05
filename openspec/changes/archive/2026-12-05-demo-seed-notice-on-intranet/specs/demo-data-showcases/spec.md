## ADDED Requirements

### Requirement: The zuiddrecht seed's maintenance notice is for the intranet's readers
The zuiddrecht seed's maintenance notice ("Case system maintenance on Saturday, 08:00 to 12:00") MUST target the
`communicatie` group only, so it shows above the intranet that group runs (board LpIntranet1440) and not above the
Today, start, department or management pages, whose boards draw no notice.

#### Scenario: Pieter opens Today after loading the demo
@e2e exclude Unit: phpunit tests/Unit/Service/DemoSeedIntegrityTest.php (the notice targets communicatie)
- GIVEN an administrator ran `occ launchpad:demo:load`
- WHEN Pieter (vergunningen, medewerkers, bedrijfsvoering) opens Today
- THEN no maintenance notice shows above the page
- AND Team Communicatie still sees it above the intranet
