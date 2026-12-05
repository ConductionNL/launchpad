# Tasks

- [x] 1. Spec: proposal, design, the demo-data-showcases delta.
- [x] 2. `lib/Service/DemoSeedRename.php`: the columns, the name check, one REPLACE per column.
- [x] 3. `lib/Command/DemoRenameCommand.php`, registered in `appinfo/info.xml`.
- [x] 4. `tests/Unit/Service/DemoSeedRenameTest.php`: every text column and nothing else, refused names, the command's report and failure.
- [x] 5. workspace-demo: `styles/<set>/rename` applied by `./demo style` (separate PR there). (workspace-demo#105, e93d169: `demo` rename_texts runs `occ launchpad:demo:rename` per line of styles/<set>/rename and reverses it when the style is left; styles/baarn/rename is `Zuiddrecht=Baarn`.)
