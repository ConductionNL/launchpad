## ADDED Requirements

### Requirement: A news placement can leave out categories

The announcements widget SHALL leave out every news item whose category is listed in `content.excludeCategories`,
before `content.limit` is applied. Without `excludeCategories` the widget SHALL show every category.

#### Scenario: Default shows every category

- **GIVEN** an announcements widget without `excludeCategories`
- **WHEN** it renders news in the categories Facilitair and Privacy
- **THEN** both items are shown

#### Scenario: Excluded category is skipped and the limit is filled from the rest

- **GIVEN** an announcements widget with `excludeCategories: ["Facilitair"]` and `limit: 1`
- **WHEN** the newest item is in Facilitair and the next one in Privacy
- **THEN** the widget shows only the Privacy item
