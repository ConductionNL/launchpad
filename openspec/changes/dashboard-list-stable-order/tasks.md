# Tasks: dashboard-list-stable-order

- [x] `DashboardMapper`: `addOrderBy('id', 'ASC')` after `created_at` in findByUserId, findByGroup and findGroupSharedInGroups
- [x] PHPUnit: DashboardMapperCoverageTest (findByUserId, findByGroup, findVisibleToUser group bucket traces), mapper-queries golden fixture re-recorded
- [x] checked live on PostgreSQL: dashboards-tree-ui.spec.ts repeated, children in creation order every run
