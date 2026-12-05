# Delta: dashboard-language-content

## MODIFIED Requirements

### Requirement: The workspace page shows the reader's language (REQ-LANGUI-002)

When a dashboard has more than one variant, the workspace page MUST show the variant that matches the reader's
Nextcloud language, and the primary with a visible note when none matches. For a reader who may not change the
dashboard, the variants come from the published version's snapshot (dashboards REQ-PUB-003), so a draft rename or a
draft widget tree in one language is not shown until the dashboard is published; there is no per-language
publication, one draft and one published version cover every language.

#### Scenario: Reader in Dutch

- **GIVEN** "Intranet" has Dutch and English variants and Jan's Nextcloud language is Dutch
- **WHEN** Jan opens "Intranet"
- **THEN** he sees the Dutch name and description

#### Scenario: Reader in German

- **GIVEN** the same dashboard and Petra's language is German
- **WHEN** Petra opens it
- **THEN** she sees the primary variant and a note "Shown in the primary language"

#### Scenario: A draft rename stays with the editors

- **GIVEN** "Intranet" is published and Femke renames the Dutch variant in the Languages tab and saves
- **WHEN** Jan opens it before she publishes
- **THEN** he sees the published Dutch name, and the new name after she publishes

@e2e exclude a reader page in another language needs a second dashboard language set up through the language tabs; pinned by PHPUnit on PlacementReader::languagesForViewer and DashboardPayloads
