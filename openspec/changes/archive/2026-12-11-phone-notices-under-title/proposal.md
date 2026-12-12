# Proposal: phone-notices-under-title

## Why

Board LpMobile draws the phone's install offer ("Put Launchpad on your home screen") and the hidden-widgets notice under
the dashboard's title widget, as plain white cards with the set's hairline edge. Live, both rendered above the grid, so
above the title widget, and the notice was Nextcloud's tinted info note (compdiff LpMobile: the notice card 5 flags,
border absent and colour; pageHeader titleY 352 against the board's 187). REQ-PLB-009 said "above the first widget" and
REQ-MRA-007 "at the top of the workspace", written before the title became a widget (REQ-TTL-002). Boards are canon.

## What changes

- On a phone, in view mode, outside kiosk, on a dashboard with a title widget, both notices render inside the title
  widget's cell, under the title; that cell keeps the height of its content. Without a title widget, on a wider screen
  or in edit mode nothing moves.
- The hidden-widgets notice is a white card with a 1px border, 10px radius and 10/12px padding (board LpMobile).

## Impact

`src/views/Views.vue` (`phoneNoticesInTitle`, `isTitleCell`, `gridLayout`, `packsCardsUp`),
`src/components/Workspace/PhoneHiddenNotice.vue`, `src/styles/workspace.css`, e2e `phone-hidden-widgets-named.spec.ts`.
