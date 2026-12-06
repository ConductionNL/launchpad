# Tasks

- [x] AttentionWidget `content.layout: "rows"` (mark, text, app chip, action; ruled; no row filter)
- [x] vitest: the row's parts in order, no filter; no mark without the option
- [x] zuiddrecht seed Start "Today first" `layout: "rows"`
- [ ] Measure LpStart on zuiddrecht-baarn (Today first firstRowInsetLeft 25, card height)
  - Not reached 6 Dec 2026 (pipelinq overflow, NC 34 + PG 16, launchpad + thematiq development with baarn, zuiddrecht-boards seed, OpenRegister zuiddrecht example set): compdiff LpStart `--lang en --ds baarn` pairs Today first (title inset 25, header 18/300, separator 1, 0 flags) but live draws 'Nothing needs your attention right now.' because pieter has no case past its deadline here (dossiq recomputes a deadline from the statutory term, so a sandbox case cannot be made overdue); the rows need the workspace-demo zuiddrecht data.
