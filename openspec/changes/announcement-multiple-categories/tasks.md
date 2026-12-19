# Tasks

- [x] 1. `categories` column and migration `Version002030Date20261219190000` that converts the single category
- [x] 2. `Announcement::getCategoryList` / `setCategoryList`; `AnnouncementInput` takes `categories` and the older `category`
- [x] 3. Followers of every category are notified; widget, first-paint card and public news widget match any category
- [x] 4. The form's category field is a multi-select that takes a typed new category
- [x] 5. Unit tests: `AnnouncementInputTest`, `AnnouncementFollowNotifierTest`, `announcementCategory.spec.js`, `AnnouncementDialog.edit.spec.js`
- [ ] 6. Live check on a NC35: an announcement with two categories, one typed new; both show on the card and in the filter
