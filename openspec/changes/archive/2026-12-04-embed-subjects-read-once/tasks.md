# Tasks: embed-subjects-read-once

- [x] 1.1 `EmbedSubjectCache`: keep, read and forget the embed subjects in the distributed cache (`lib/Service/Embed/EmbedSubjectCache.php`)
- [x] 1.2 `DashboardAudience::isEmbedded` answers from the kept list and keeps it on a miss (`lib/Service/DashboardAudience.php`)
- [x] 1.3 `EmbedObjectStore` drops the kept list on every token save and delete (`lib/Service/Embed/EmbedObjectStore.php`)
- [x] 1.4 Tests (`tests/Unit/Service/Embed/EmbedSubjectCacheTest.php`, `DashboardAudienceTest`, `EmbedObjectStoreTest`)
- [x] 2.1 Live: page render CPU, TTFB and page totals before/after on the sandbox reference stack (PR body)
