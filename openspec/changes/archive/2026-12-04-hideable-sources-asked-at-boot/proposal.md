# Proposal: hideable-sources-asked-at-boot

## Why

A list or number that hides when its register/schema is not on the instance
waits for OpenRegister's answer before it reads (REQ-TMPL-022). The question
was sent by the dashboard view's placements watcher, after the app's first
render, so on a full load every such widget's own reads (schema + rows) left
only after a whole extra request: on the KvK boards the "Mijn werkvoorraad"
lists started at ~820-870 ms (Vandaag) and ~1094 ms (Dashboard), after the
probe's `objects/reads` batch returned.

## What

`main.js` asks about the hideable sources of the dashboard the page carries
(`dashboardFirstLoad.active.placements`) at boot, next to the first-screen
renderer preload (`probeFirstLoadSources`). `isSourceAvailable` already
shares one answer per source per page, so the view's own question finds it
in or under way. The widgets still wait for the answer; only the moment the
question is asked changes.
