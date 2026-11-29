---
title: Publishing a dashboard
sidebar_label: Publishing
---

<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2
-->

# Publishing a dashboard

Colleagues see one version of your dashboard: the published version.
Everything you change after that goes into a draft. Colleagues see the draft only once you publish it.

## What a draft is

Every save makes a new version of the dashboard.
That holds for Save in edit mode and for Save in the dashboard settings.
A version holds the whole dashboard: its widgets, its columns, its look and every language.

The newest version is the draft when it is not the published one.
There is one draft and one published version at a time.

## Who sees what

| Who | What they see |
|---|---|
| You, administrators and colleagues who may change the dashboard | The draft, with a bar that says colleagues do not see it yet |
| Colleagues who may only view it | The published version, or nothing when nothing is published |
| The start page, the kiosk screen, the public link and every embed | The published version |

A dashboard nobody else can see publishes on Save.
Think of a personal dashboard without shares, public link, kiosk link or embed.
It shows no draft bar.
The draft flow starts once someone else can see it.

## The draft bar

While you work in a draft, a bar runs under the page header.
It names the version colleagues still see.

- **Publish now** makes the draft the published version.
- **Schedule** opens the Publication tab to pick a moment.
- **View published version** shows what colleagues see, read-only.

In edit mode the bar sits under the edit bar.
**Save and publish** saves your changes and publishes them in one go.

Only the owner of the dashboard and administrators can publish.
Others who may change it see the bar without buttons, with the name of who can publish.

## Scheduling

Open the dashboard settings and choose the tab **Publication**.

1. Under **Schedule publication**, pick when the draft goes live.
2. Optionally pick when it goes offline.
3. Choose **Save schedule**.

Until the moment comes, colleagues keep seeing the published version.
A time in the past is refused, and the tab says why.

To change the moment, choose **Change schedule**.
To drop it, choose **Cancel schedule**: the draft stays a draft.

**Goes offline on** takes the dashboard offline for everyone.
No older version comes back.
Publish again when you want it back.

**Take offline** on the card Published does the same at once.

## Viewing an older version

Open the dashboard settings and choose the tab **Versions**.
The column Status marks the published version and the draft.

Choose **View** on a version to see it on the page, read-only.
A bar says whose version it is and which version colleagues see.
The address ends in `?version=` and the number, so you can share the view with a co-editor.

- **Back to the current version** returns to your draft. Nothing is saved.
- **Restore this version** asks first, then makes a new draft with that content.

Colleagues who may only view the dashboard cannot open versions.

## Restoring a version

Restoring never publishes.
The restored content becomes a new draft, and the version before it stays in the list.
Colleagues keep seeing the published version until you publish the draft.
