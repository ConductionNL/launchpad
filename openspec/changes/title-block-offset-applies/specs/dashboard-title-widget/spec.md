## ADDED Requirements

### Requirement: The title block offset applies outside edit mode

The title widget's `content.blockOffset` SHALL move the centred text and figures on a page in view mode as it does in
edit mode; the view-mode padding of the title SHALL keep `--lp-title-block-start-padding` and
`--lp-title-block-end-padding`.

#### Scenario: A placement with a negative offset
- **GIVEN** a title placement with `content.blockOffset: -15`
- **WHEN** the dashboard renders outside edit mode
- **THEN** the title block's bottom padding is 30px and the block sits 15px higher in its cell

#### Scenario: A placement without an offset
- **GIVEN** a title placement without `blockOffset`
- **WHEN** the dashboard renders outside edit mode
- **THEN** the block has no vertical padding, as before

### Requirement: A title can set its figure numbers as a heading

With `content.figureNumbersAsHeading: true` and at least one figure, the title widget SHALL set each figure number in
`var(--cn-title-figure-number-font-family, inherit)` at line height 1.2 without letter spacing. Without it the numbers
keep the library's style.

#### Scenario: The registratie page in the kvk set
- **GIVEN** the kvk-boards seed is loaded
- **WHEN** sanne.verhoeven opens "Vandaag"
- **THEN** the four figure numbers are Ciutadella at a 33.6px line, the tiles are 76.6px high, and "termijnen deze week" is in the set's warning orange

#### Scenario: A title without the option
- **GIVEN** a title placement with figures and no `figureNumbersAsHeading`
- **WHEN** it renders
- **THEN** the numbers keep the library's face, line height and letter spacing

### Requirement: A placement can set the summary line height through a --cn-* variable

The summary sentence SHALL use `var(--cn-title-summary-line-height, var(--lp-title-summary-line-height, 1.4))`.

#### Scenario: A page without either variable
- **GIVEN** a title placement that sets neither variable
- **WHEN** the summary renders
- **THEN** its line height is 1.4
