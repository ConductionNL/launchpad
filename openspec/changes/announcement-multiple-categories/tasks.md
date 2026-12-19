# Tasks

- [x] 1. `categories` column and migration `Version002030Date20261219190000` that converts the single category
- [x] 2. `Announcement::getCategoryList` / `setCategoryList`; `AnnouncementInput` takes `categories` and the older `category`
- [x] 3. Followers of every category are notified; widget, first-paint card and public news widget match any category
- [x] 4. The form's category field is a multi-select that takes a typed new category
- [x] 5. Unit tests: `AnnouncementInputTest`, `AnnouncementFollowNotifierTest`, `announcementCategory.spec.js`, `AnnouncementDialog.edit.spec.js`
- [x] 6. Live check on a NC35 (19 Dec): picker offers the categories in use, "Privacy" picked and "Nieuwsbrief" typed, published with both; an older row converts to a list of one
