# Design
- `PeopleWidgetService::SORT_BIRTHDAY`. `listBrowsePage` sends it down the candidate path (like `group`): the full
  directory or the group filter's members, then `sortCandidates` ranks by `computeDaysToBirthday` of the birthdate
  the viewer may see (`visibleValue`, same scope rules as the profile payload).
- The payload is unchanged: each person already carries `birthdate` when `showBirthdays` is on, which is all a
  client needs to label "today" / "tomorrow".
- `DemoSeedAccounts::seedBirthdays` writes `PROPERTY_BIRTHDATE` through the shared `writeProperties` (scope kept, one
  update per changed account); a 29 February birthday in a non-leap year takes 1984.
