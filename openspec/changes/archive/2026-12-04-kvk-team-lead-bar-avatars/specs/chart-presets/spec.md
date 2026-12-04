## ADDED Requirements

### Requirement: A bar list can show an initials avatar per row

A content-based chart placement with `chartKind: 'bar-list'` and `content.barListAvatars: true` SHALL hand
`barListAvatars` to the chart widget, which draws an initials avatar before each row label. Without the key the
placement SHALL hand nothing, so the bar list is unchanged.

#### Scenario: Avatars switched on

- **GIVEN** a bar-list placement with `barListAvatars: true`
- **WHEN** the page renders the chart
- **THEN** the chart widget receives `barListAvatars` true

#### Scenario: Default

- **GIVEN** a bar-list placement without `barListAvatars`
- **WHEN** the page renders the chart
- **THEN** the chart widget receives no `barListAvatars`
