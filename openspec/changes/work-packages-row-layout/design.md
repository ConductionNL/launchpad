# Design

Two computed values pass the placement's choice through to CnStatusList, whitelisted to the values the list accepts
(`below` / `relative`); anything else falls back to the list's own defaults (`end` / `label`) so a typo in seed or
manifest configuration never trips the list's prop validator. No form field: seed and manifest configuration, like
`statusVariants` and `noteOpenCount`.
