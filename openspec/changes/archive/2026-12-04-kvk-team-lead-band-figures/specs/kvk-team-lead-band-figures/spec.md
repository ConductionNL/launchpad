## MODIFIED Requirements

### Requirement: A placement can set the title widget's summary line-height

The title widget SHALL draw its summary sentence at `var(--cn-title-summary-line-height, 1.4)`, a name a placement's
`styleConfig.cssVars` passes to the widget.

#### Scenario: Not set
- **GIVEN** a title widget placement that does not set `--cn-title-summary-line-height`
- **THEN** the summary is drawn at line-height 1.4, as before

#### Scenario: The kvk team lead start page
- **GIVEN** the kvk example set's teamleider dashboard
- **WHEN** ruud.hofstede opens his start page
- **THEN** the summary is drawn at line-height 1.2, the figure numbers in the KVK heading font at line-height 1.2, and
  the "termijnen deze week" number in KVK orange
