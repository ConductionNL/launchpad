## ADDED Requirements

### Requirement: REQ-TTL-018 The space between the title and its line is configurable
The title widget's content MAY carry `textGap`, a number of pixels from 0 to 48. The widget SHALL draw that space
between the title and its line. An absent, non-numeric or out-of-range `textGap` SHALL keep the stylesheet's gap
(4px, 6px for a greeting heading).

#### Scenario: A department dashboard with its chip under the name
- GIVEN a title in description mode with textGap 16
- WHEN the dashboard opens
- THEN the kind chip stands 16px under the name

#### Scenario: Without textGap nothing changes
- GIVEN a title without textGap
- THEN the title and its line stand 4px apart
