# Design

- Same contract as nextcloud-vue CnHeaderWidget's `content.emblem` (REQ "a greeting can carry the emblem"), so the
  converted header keeps its meaning. The check whether the theme names an emblem runs once on mount, as there.
- The title row's gap is 24px; the emblem pulls 8px back with a negative end margin so the text sits 16px after it
  (`--lp-title-emblem-gap`), as the boards measure (emblem 52 + 16 = the 68px titleX offset). Size via
  `--lp-title-emblem-size`, default 52px.
- Dashboards converted before this change keep no emblem; a fresh seed (every demo image) converts again.
