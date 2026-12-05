# Tasks

- [x] 1. Spec: proposal, design, the demo-data-showcases delta.
- [x] 2. `lib/Service/DemoSeedRename.php`: the columns, the name check, one REPLACE per column.
- [x] 3. `lib/Command/DemoRenameCommand.php`, registered in `appinfo/info.xml`.
- [x] 4. `tests/Unit/Service/DemoSeedRenameTest.php`: every text column and nothing else, refused names, the command's report and failure.
- [x] 5. workspace-demo: `styles/<set>/rename` applied by `./demo style` (workspace-demo main: `rename_texts` in `demo`, `styles/baarn/rename`; launchpad#3428 merged).
