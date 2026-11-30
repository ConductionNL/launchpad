# Tasks: calendar-join-button

- [x] 1. nextcloud-vue `CnCalendarWidget` (REQ-CAL-021): the Join button in the `list` and `start` layouts for an event
      with an http(s) `url`, `Join` in every catalogue. Verify: jest on the renderer and in Dutch. PR to base `main`,
      released.
      Done: nextcloud-vue#2538 (also the start-time list as a week without day headings), released in 2.268.0.
- [x] 2. launchpad `CalendarWidgetService` (REQ-CAL-021): `url` on internal and external events, null for a missing
      address or another scheme. Verify: PHPUnit on both normalisers. Raise `@conduction/nextcloud-vue` to the release.
      Done: launchpad#2789 (url), nextcloud-vue raised to 2.268.0.
- [ ] 3. Showcase sandbox: the online demo meeting carries a Talk address; the calendar cards of the showcases show
      Deelnemen at 1920 and 1440 against their boards (pixel rounds r12/r13).
