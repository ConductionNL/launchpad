# Design

The widget already hands `CnStatusList` an item status `{ label, variant }`; the variant now comes from
`content.statusVariants[status]` when that is one of `CnStatusBadge`'s variants, `info` otherwise. Matching is on the
exact status name OpenProject returns (a placement is configured for one instance's statuses). No form field: the
option is seed and manifest configuration; the picker keeps its scope, project and limit fields.
