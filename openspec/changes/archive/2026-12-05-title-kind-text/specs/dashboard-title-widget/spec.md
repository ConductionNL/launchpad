## ADDED Requirements

### Requirement: REQ-TTL-017 A title can carry its own kind chip text
The title widget's content MAY carry `kindText`, a reader text. In description mode, at two or more rows high, a
non-blank `kindText` SHALL be drawn as the kind chip instead of the computed kind of dashboard. A blank or absent
`kindText` SHALL keep the computed chip; in greeting or none mode no chip SHALL be drawn.

#### Scenario: A department dashboard names itself and who shared it
- GIVEN a title in description mode with kindText "Department dashboard · shared by Marieke Jansen"
- WHEN the dashboard opens
- THEN the chip reads "Department dashboard · shared by Marieke Jansen"

#### Scenario: Without kindText nothing changes
- GIVEN a title in description mode without kindText on the reader's default personal dashboard
- THEN the chip reads "Personal dashboard · opens first"

#### Scenario: The seed's department dashboard
- GIVEN the zuiddrecht demo seed is loaded
- WHEN the Permits team dashboard opens
- THEN its title row shows the name and the chip "Department dashboard · shared by Marieke Jansen", not the greeting
