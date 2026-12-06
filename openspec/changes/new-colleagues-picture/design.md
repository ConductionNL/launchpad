# Design
Seed configuration only; the generic option lives in nextcloud-vue (people list `listAvatar: 'picture'`). Launchpad passes
the placement content through unchanged. The lock bump ships in the same PR so the key is never seeded against a
nextcloud-vue that does not know it.
