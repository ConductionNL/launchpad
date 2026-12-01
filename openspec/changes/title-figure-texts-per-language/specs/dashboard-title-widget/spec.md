## ADDED Requirements

### Requirement: REQ-TTL-012 The figures' labels and captions show in the reader's language

The `title` widget SHALL resolve each figure's `label` and `caption` in the reader's language, with the primary
language as fallback, as it does for the summary sentence.

#### Scenario: A caption stored as a language map

- **GIVEN** a title placement whose figure has `caption` `{"nl": "open zaken"}`
- **WHEN** a Dutch reader opens the page
- **THEN** the figure shows "open zaken" under its number

#### Scenario: Both sides list the same texts

- **GIVEN** `lib/widget-text-paths.json` lists the `title` paths
- **WHEN** the frontend registry is loaded
- **THEN** the `title` entry declares the same translatable paths
