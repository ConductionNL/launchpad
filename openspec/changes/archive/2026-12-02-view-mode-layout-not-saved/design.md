# Design

The grid (nextcloud-vue CnDashboardGrid) emits `layout-change` for GridStack's `change`, which also fires for
size-to-content measuring and packing when the grid is not on split rows. Filtering in the library would change
behaviour for every consumer; launchpad knows whether the user is editing, so the gate sits in Views:
`onGridLayoutChange(placements)` calls `updatePlacements` only when `isEditMode` is true. In edit mode a draft holds
the change (REQ-EDIT-001) as before.
