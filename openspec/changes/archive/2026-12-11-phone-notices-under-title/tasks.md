# Tasks: phone-notices-under-title

- [x] 1. `phoneNoticesInTitle` + the notices inside the title cell (size to content) in `Views.vue`; the notice card's
   board look in `PhoneHiddenNotice.vue`; the in-cell spacing in `workspace.css`.
- [x] 2. e2e: `phone-hidden-widgets-named.spec.ts` asserts the notice sits under the title widget at 390 px.
- [x] 3. Live: NC 34.0.7 + PostgreSQL 16 + APCu/Redis, at 390 px: the notice renders below the title widget with a
   white background and a 1px border (see the PR for the run).
