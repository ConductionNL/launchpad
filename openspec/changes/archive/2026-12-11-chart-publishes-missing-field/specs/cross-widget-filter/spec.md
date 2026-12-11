# cross-widget-filter Delta: chart-publishes-missing-field

## MODIFIED Requirements

### Requirement: REQ-CWF-008 Widget manifest declares publishes/consumes; dashboard validates compatibility

(Only the scenario below changes; the requirement text and its other scenario stay as they are.)

#### Scenario: Publishing from missing field

- **GIVEN** a widget manifest declaring `publishes: [{dimension: "gemeenteCode", fromField: "missingField"}]` where `missingField` is not in the widget's data shape
- **WHEN** the widget renders
- **THEN** the dashboard SHALL log a manifest-validation error and disable bus participation for that widget (no clicks publish)
- **AND** for a chart the widget's data shape is its data source's grouping field (`groupBy`, a name or `{field}`); a declaration without `fromField` publishes the picked field and is not checked, and a chart without a grouping (fixed categories) is not checked
