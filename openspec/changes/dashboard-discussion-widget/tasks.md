# Tasks

- [x] `discussion` widget type in `src/constants/widgetRegistry.js` (`DiscussionWidget`, `DiscussionWidgetForm`), offered only with Talk and OpenRegister (`requiresAlso`)
- [x] `DiscussionWidget` reuses the panel's logic (collaborative check, own shares, Sharing switch) and explains a dashboard that is not shared
- [x] Fixed panel removed from `src/views/Views.vue`; the page provides `dashboardDiscussionContext`
- [x] `lib/widget-text-paths.json` and `FirstPaintPage::REQUIRES_APP` / `REQUIRES_ALSO` list the type
- [x] Tests: `DiscussionWidget.spec.js` (moved from `DashboardDiscussion.spec.js`), `ViewsTalkDisabled.spec.js`, `FirstPaintPageTest`
- [x] Translations: en, nl and the other catalogues
- [ ] Laptop: place the widget on a shared dashboard with Talk and check the conversation and the revoked-user refusal
