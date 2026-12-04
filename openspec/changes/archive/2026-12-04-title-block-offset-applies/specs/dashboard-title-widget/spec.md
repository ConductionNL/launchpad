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
