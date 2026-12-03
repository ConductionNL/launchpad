# Design
`pageName` keeps the `/dashboards/:id` check (id or uuid). Without an `id` parameter it reads the catch-all's
`pathMatch` (an array of segments in vue-router 4, a string tolerated) and accepts the active dashboard when its
non-empty `slug` equals the last segment, which is how a slug chain names its leaf. The start page (no
`pathMatch`), an address whose last slug is another dashboard's, and a dashboard without a slug publish nothing.
No server change; the store's dashboards already carry `slug` (`Dashboard::jsonSerialize`).
