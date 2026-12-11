# Tasks: dashboard-create-action

- [x] 1. Column `create_action` on `launchpad_dashboards`, entity field `createAction` in the owner and viewer payloads, validator `DashboardCreateAction`, a fork keeps it. PHPUnit: `DashboardCreateActionTest`, `DashboardSerializeGoldenTest` (REQ-DCA-001)
- [x] 2. Demo seed `createAction` per dashboard, label in every shipped language; zuidwaard seed names Nieuwe lead, Nieuwe klus, Nieuwe factuur on LpSales, LpPlanner, LpFinance. PHPUnit: `ZuidwaardBoardsTest::testTheStartPagesNameTheBoardsCreateButton` (REQ-DCA-002)
- [x] 3. The start page declares the open dashboard's action as a hidden `[data-page-create]` link in the reader's language. Vitest: `DashboardCreateAction.spec.js` (REQ-DCA-003)
- [x] 4. thematiq: the top bar reads `[data-page-create]` as the page's own create action (thematiq change `page-declared-create-action`, thematiq#3253)
- [x] 5. Live: business setup on Nextcloud 34 + PostgreSQL 16, Joost Hermans' start page shows Nieuwe lead in the top bar in nl and New lead in en; Marloes Verbrugge's shows no button
   Done 11 Dec (NC 34.0.7, PG16, launchpad and thematiq from these branches, zuidwaard set, the set's accounts created by hand): the migration adds `create_action text`; `launchpad:demo:load --seed zuidwaard-boards` writes the three actions with nl and en labels, and a second run keeps them; the bar reads Nieuwe lead (Joost, nl), New lead (Joost, en), Nieuwe klus (Ilse), Nieuwe factuur (Femke), and draws no button for Marloes. Following the link into pipelinq was not checked: pipelinq was not installed on this stack.
