## ADDED Requirements

### Requirement: The kvk team lead's header counts the late among this week's deadlines

The kvk demo seed's team lead header SHALL count, as "deadlines this week", every open case due up to today + 7
including those already past, and SHALL name the late ones as part of them ("{n} daarvan zijn al over tijd").

#### Scenario: Two of six deadlines are late
- GIVEN the kvk seed and the kvk example set, with six open cases due up to today + 7, two of them before today
- WHEN Ruud Hofstede opens his team page
- THEN the header says "6 termijnen lopen deze week af, 2 daarvan zijn al over tijd"
