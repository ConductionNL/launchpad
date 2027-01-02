# Tasks

- [x] 1. Provider class with the two URL forms (`#dashboard/<uuid>` with optional `;widget=<id>`, and `/dashboards/<id>`), with and without `/index.php`
- [x] 2. Single-dashboard visibility check reusing the rules of `getVisibleToUser()`
- [x] 3. Card: title, owner or group line, Launchpad icon; `conduction-no-access` otherwise
- [x] 4. Public resolution through the public share table
- [x] 5. Cache invalidation on dashboard update, share change, public link change and delete
- [x] 6. PHPUnit for each scenario
- [ ] 7. Newman for reader and outsider; one Playwright test that pastes a dashboard link in Text
