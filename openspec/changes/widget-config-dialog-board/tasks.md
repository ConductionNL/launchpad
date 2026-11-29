# Tasks: widget-config-dialog-board

- [x] nextcloud-vue `CnAddWidgetModal`: kicker prop, title "Set up widget: {type}" in both modes, type select only when no type is given and the host allows it, one Appearance section (shared controls merged, no duplicates where the form owns them), two-column section grid from 720 px, footer Cancel / Save; jest for each (own PR in nextcloud-vue, linked here: nextcloud-vue#2471, merged)
- [x] nextcloud-vue translations: the new strings in en and nl (and every shipped locale) (nextcloud-vue#2471)
- [ ] launchpad: raise `@conduction/nextcloud-vue`, pass the dashboard name as kicker from `Views.vue`, never show the type select; unit tests (`src/views/__tests__`)
- [ ] launchpad e2e: specs that choose a type in the modal pick it in the widget picker instead; the configure window shows the type in its title and no type select, in create and edit mode
- [ ] Live check against board LpWidgetInstellen (compdiff, Live gegevens, Afbeelding and Agenda states) and record the result in the PR
