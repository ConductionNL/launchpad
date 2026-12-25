# Announcements take several categories

## Why

Ruben, 19 Dec 2026, on the "Nieuwe aankondiging" form on cloud.conduction.nl: "Categorie zou eigenlijk een multi select
moeten zijn waaraan we kunnen toevoegen met tikken". An announcement about a privacy change in the ICT systems belongs
to both "Privacy" and "ICT", and readers who follow either should hear of it. The form had one free-text field.

## What changes

- An announcement stores a list of categories (`categories`, JSON in a new nullable column). `category` stays and holds
  the first one, so per-language category names (REQ-ATL-007), the follow index and older readers keep working.
- A migration gives every existing announcement with a category that category as its list.
- The API takes `categories` (a list); the older `category` still works and becomes a list of one.
- The form's Categorie field becomes a multi-select of the categories already in use that also takes a new one typed
  in (Enter).
- Followers of any of the categories are notified once; the Announcements widget, its category filter, the first-paint
  card and the public news widget match on any category. A placement's excluded categories hide an announcement only
  when every category it has is excluded.

## Impact

- `lib/Db/Announcement.php`, `lib/Service/AnnouncementInput.php`, `lib/Support/AnnouncementCategoryList.php`,
  `lib/Service/AnnouncementFollowNotifier.php`, `lib/Service/FirstPaintAnnouncement.php`,
  `lib/Service/PublicWidgetReadService.php`, `lib/Support/AnnouncementTexts.php`, migration `Version002030`.
- `src/dialogs/AnnouncementDialog.vue`, `src/components/Widgets/Renderers/AnnouncementsWidget*.vue`,
  `src/utils/announcementCategory.js`.
