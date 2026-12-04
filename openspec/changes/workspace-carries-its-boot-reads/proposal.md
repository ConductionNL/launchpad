# Proposal: workspace-carries-its-boot-reads

## Why

The workspace page already carries its first API reads in its initial state
(`WorkspaceApiReads`: announcements, dismissed notices, reactions, personal
layer, Files widgets' first page). Three reads every KvK start board still
sent as their own requests in the boot burst, each ~150-275 ms there (62-78 ms
alone, most of it Nextcloud's per-request bootstrap):

- `GET /api/announcements/read-state` (every workspace),
- `GET /api/dashboards/{uuid}/resolved` (a dashboard with language versions),
- `GET /api/attention/sources` (a dashboard with an attention widget).

## What

`WorkspaceApiReads::firstLoad` answers them in-process through the same
controller actions while the page renders, under the same rules as the
others (a refused or failing read is left out and the browser asks it):
the read state always, the resolved version only when the opened dashboard
has language versions (`hasVariants`, passed from the first load), and the
attention sources only when the dashboard shows a visible attention widget.
The client is unchanged: `carriedApiReads` answers the first matching GET.
