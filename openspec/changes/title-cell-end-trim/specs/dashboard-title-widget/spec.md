## ADDED Requirements

### Requirement: A title can end its ground before its grid cell ends

The title widget SHALL write `content.cellEndTrim` (px, greater than 0 and at most 64) on its grid item as the CSS
variable `--lp-cell-end-trim`, and SHALL write nothing when the option is left out or out of range.

#### Scenario: A placement with a trim
- **GIVEN** a title placement with `content.cellEndTrim: 19.4`
- **WHEN** the dashboard renders
- **THEN** the title's grid item carries `--lp-cell-end-trim: 19.4px`

#### Scenario: A placement without a trim
- **GIVEN** a title placement without `cellEndTrim`
- **WHEN** the dashboard renders
- **THEN** the grid item carries no `--lp-cell-end-trim` and the page looks as before
