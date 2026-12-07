---
kind: code
---

## Why

Board kvk/Dashboard names the KCC dashboard "Dashboard" in the top bar's brand block, while the start
pages read "Intranet" (the apps menu's title for LaunchPad). The top bar belongs to the theme (thematiq),
which cannot know which dashboard LaunchPad shows: LaunchPad changes dashboards without a reload.

## What changes

- Generic: while a dashboard is open by its address (`/dashboards/:id`), LaunchPad publishes its name as
  `data-page-name` on the root element (src/utils/pageName.js, WorkspaceApp), and takes it away on the
  start page and when the workspace unmounts. LaunchPad reads nothing back; the attribute is information.
- A theme decides whether to show it: thematiq shows it in the brand only for a set that opts in
  (`--thematiq-brand-name: menu`, kvk). Without such a theme nothing on the page changes.
- KVK: nothing to configure here; the seed's KCC dashboard is already named "Dashboard".
