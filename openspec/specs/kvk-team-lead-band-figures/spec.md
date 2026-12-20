# kvk-team-lead-band-figures Specification

## Purpose
compdiff kvk 20261203-0634 (launchpad 383a045), board kvk/LpTeamLead:
- The greeting still sits 5.2px low and the summary line still measures 23.8 (board 20.4). The fix in
  kvk-team-lead-greeting-band set `--lp-title-summary-line-height` through `styleConfig.cssVars`, but CnWidgetWrapper
  passes only `--cn-*` names, so the variable never reached the widget.
- The four figure numbers are drawn in the body font at line-height 1.1; the board draws them in the heading font at 1.2.
- "termijnen deze week" is drawn in Nextcloud's warning text colour (rgb 102, 71, 0); the board uses KVK orange #f56600.

## Requirements

### Requirement: A placement can set the title widget's summary line-height

The title widget SHALL draw its summary sentence at `var(--cn-title-summary-line-height, 1.4)`, a name a placement's
`styleConfig.cssVars` passes to the widget.

#### Scenario: Not set
- **GIVEN** a title widget placement that does not set `--cn-title-summary-line-height`
- **THEN** the summary is drawn at line-height 1.4, as before

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/TitleWidget.summaryLineHeight.style.spec.js 'draws the summary at 1.4 unless a placement sets --cn-title-summary-line-height' (vitest, stylesheet grounding)

#### Scenario: The kvk team lead start page
- **GIVEN** the kvk example set's teamleider dashboard
- **WHEN** ruud.hofstede opens his start page
- **THEN** the summary is drawn at line-height 1.2, the figure numbers in the KVK heading font at line-height 1.2, and
  the "termijnen deze week" number in KVK orange

@e2e exclude covered by DemoSeedScenarioFactsTest::testTheKvkTeamLeadBandDrawsTheSummaryAndFigureNumbersAtTheBoardsLineHeight (phpunit, the seeded band)
