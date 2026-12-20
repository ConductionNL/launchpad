# Delta: dashboard-talk-leaf

## RENAMED Requirements

- FROM: `### Requirement: REQ-LEAF-002 Discussion surface renders only on shared dashboards`
- TO: `### Requirement: REQ-LEAF-002 The discussion is a widget on shared dashboards`

## MODIFIED Requirements

### Requirement: REQ-LEAF-002 The discussion is a widget on shared dashboards

The Talk discussion of a dashboard SHALL be a widget of type `discussion` ("Discussion", nl "Discussie"), placed, sized
and removed like any other widget. It SHALL be on no dashboard unless its owner adds it, and the page SHALL NOT render a
discussion panel of its own. The widget SHALL render the open dashboard's conversation through the Talk integration leaf
(integration `talk`, register `launchpad`, schema `dashboard`, the dashboard's uuid) only on a dashboard that is
genuinely collaborative: `type === 'group_shared'`, a dashboard shared with the reader, or the reader's own dashboard
with at least one share. On any other dashboard it SHALL say that a discussion needs a shared dashboard and SHALL NOT
request the leaf or create a Talk room. With the dashboard's conversation switched off in its Sharing tab (REQ-LEAF-006)
it SHALL say so instead of rendering the conversation.

#### Scenario: Group dashboard shows the discussion widget

- **GIVEN** a `group_shared` dashboard scoped to group `marketing` with a discussion widget placed on it
- **WHEN** a member of `marketing` opens that dashboard
- **THEN** the widget MUST render the dashboard's Talk conversation

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/DiscussionWidget.spec.js 'mounts the talk leaf on a group dashboard, keyed by the dashboard uuid' (vitest)

#### Scenario: Shared personal dashboard shows the discussion widget

- **GIVEN** a personal dashboard the owner has shared with user `alice`, with a discussion widget
- **WHEN** the owner or `alice` opens the dashboard
- **THEN** the widget MUST render the dashboard's Talk conversation

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/DiscussionWidget.spec.js "mounts on my dashboard once its shares are read, and asks nothing for someone else's" (vitest)

#### Scenario: Unshared personal dashboard explains instead

- **GIVEN** a personal dashboard with no shares and a discussion widget
- **WHEN** its owner opens it
- **THEN** the widget MUST say that a discussion needs a shared dashboard
- **AND** no Talk room MUST be created and the leaf MUST NOT be requested

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/DiscussionWidget.spec.js 'says a discussion needs a shared dashboard on my unshared dashboard, and mounts no leaf' (vitest)

#### Scenario: No panel without the widget

- **GIVEN** a shared dashboard without a discussion widget, with OpenRegister and Talk installed
- **WHEN** a reader opens it
- **THEN** no discussion MUST render above or in the grid

@e2e exclude covered by src/views/__tests__/ViewsTalkDisabled.spec.js 'shows no fixed discussion panel with Talk installed: the discussion is a widget' (vitest; a group dashboard without a discussion widget, OpenRegister and Talk installed)

#### Scenario: The picker offers the widget only with both apps

- **GIVEN** a viewer for whom Talk or OpenRegister is not enabled
- **WHEN** they open Add widget
- **THEN** the picker MUST NOT offer Discussion
- **AND** with both apps enabled it MUST offer it

@e2e exclude Needs Talk and OpenRegister on the instance; pinned by DiscussionWidget.spec.js, ViewsTalkDisabled.spec.js and FirstPaintPageTest.

### Requirement: REQ-LEAF-004 Graceful degradation without Talk

When the Talk app or OpenRegister is not installed or is disabled, the leaf MUST degrade silently: the picker does not
offer the discussion widget, a placed one renders nothing and requests nothing, no error is logged per page view, and
every other dashboard function remains unaffected. LaunchPad MUST NOT hard-depend on Talk.

#### Scenario: Talk absent

- **GIVEN** an instance where Talk is not installed
- **WHEN** a user opens a `group_shared` dashboard that has a discussion widget
- **THEN** the dashboard MUST render fully with no discussion and no user-visible error

@e2e exclude Needs an instance without Talk; pinned by ViewsTalkDisabled.spec.js and DiscussionWidget.spec.js.
