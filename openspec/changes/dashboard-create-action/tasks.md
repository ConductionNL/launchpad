# Tasks: dashboard-create-action

- [x] 1. Column `create_action` on `launchpad_dashboards`, entity field `createAction` in the owner and viewer payloads, validator `DashboardCreateAction`, a fork keeps it. PHPUnit: `DashboardCreateActionTest`, `DashboardSerializeGoldenTest` (REQ-DCA-001)
- [x] 2. Demo seed `createAction` per dashboard, label in every shipped language; zuidwaard seed names Nieuwe lead, Nieuwe klus, Nieuwe factuur on LpSales, LpPlanner, LpFinance. PHPUnit: `ZuidwaardBoardsTest::testTheStartPagesNameTheBoardsCreateButton` (REQ-DCA-002)
- [x] 3. The start page declares the open dashboard's action as a hidden `[data-page-create]` link in the reader's language. Vitest: `DashboardCreateAction.spec.js` (REQ-DCA-003)
- [ ] 4. thematiq: the top bar reads `[data-page-create]` as the page's own create action (thematiq change `page-declared-create-action`)
- [ ] 5. Live: business setup on Nextcloud 34 + PostgreSQL 16, Joost Hermans' start page shows Nieuwe lead in the top bar in nl and New lead in en, and it opens pipelinq's create dialog; Marloes Verbrugge's shows no button
