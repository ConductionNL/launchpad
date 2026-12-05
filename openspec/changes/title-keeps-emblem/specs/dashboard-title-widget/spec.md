## ADDED Requirements

### Requirement: REQ-TTL-016 The title can carry the emblem
A title widget whose content sets `emblem` MUST draw it left of the title text, 52px high and 16px before the text:
`true` draws the theme's emblem (`--nldesign-emblem-url`), a URL draws that image. It MUST draw nothing when `emblem`
is `true` and the theme names no emblem, when the key is absent, or at one row high. Converting a ground greeting
header into the title (REQ-TTL-008) MUST keep the header's `emblem`.

#### Scenario: Today in a style with arms
@e2e exclude Unit: vitest src/components/Widgets/Renderers/__tests__/TitleWidget.spec.js
- GIVEN Today's ground header with `emblem: true`, converted into the title widget
- AND the house style names `--nldesign-emblem-url`
- WHEN Pieter opens Today
- THEN the arms show left of "Today", 52px high, the title 16px after them

#### Scenario: A theme without an emblem
@e2e exclude Unit: vitest src/components/Widgets/Renderers/__tests__/TitleWidget.spec.js
- GIVEN a title with `emblem: true` and a theme that names no emblem
- WHEN a reader opens the dashboard
- THEN no emblem box is drawn and the title starts where it did

#### Scenario: A title without the key
@e2e exclude Unit: phpunit tests/Unit/Service/TitlePlacementServiceTest.php
- GIVEN a ground header without `emblem`
- WHEN it is converted into the title
- THEN the title's content has no `emblem` and the title looks as before
