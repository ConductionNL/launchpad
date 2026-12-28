# kvk-team-lead-greeting-band Specification

## Purpose
compdiff kvk 20261202-2158 on board kvk/LpTeamLead flags the greeting high: titleY 140.2 live against 135 on the
board. The summary sentence under it runs at line-height 1.4 (17px, 23.8px line) where the board draws 1.2 (20.4px),
and the centred block sits a few pixels low in the band.

## Requirements

### Requirement: A placement can set the title widget's summary line height

The title widget SHALL draw its summary sentence at `var(--lp-title-summary-line-height, 1.4)`, so a placement can
tighten it through `styleConfig.cssVars` and every other page keeps line-height 1.4.

#### Scenario: A page without the variable

- **GIVEN** a title widget placement that does not set `--lp-title-summary-line-height`
- **WHEN** the page renders the summary sentence
- **THEN** its line-height is 1.4

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/TitleWidget.summaryLineHeight.style.spec.js 'draws the summary at 1.4 unless a placement sets --cn-title-summary-line-height' (vitest, stylesheet grounding; the variable is spelled --cn-title-summary-line-height since kvk-team-lead-band-figures)

#### Scenario: The team lead views Mijn team in the kvk set

- **GIVEN** the kvk-boards seed is loaded
- **WHEN** ruud.hofstede opens "Mijn team"
- **THEN** the summary sentence has line-height 1.2 and the greeting sits 5px higher than before, at y 135 as on board kvk/LpTeamLead

@e2e exclude covered by tests/Unit/Service/DemoSeedScenarioFactsTest.php 'testTheKvkTeamLeadBandDrawsTheSummaryAndFigureNumbersAtTheBoardsLineHeight' (PHPUnit: the kvk-boards seed sets --cn-title-summary-line-height to 1.2 on the Mijn team band, and the 1.4 default is asserted in TitleWidget.summaryLineHeight.style.spec.js; the pixel position follows from the line height and is compared by compdiff, not asserted here)
