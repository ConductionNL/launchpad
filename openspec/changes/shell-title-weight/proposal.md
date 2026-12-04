# Proposal: shell-title-weight

## Why

The first-paint shell drew a board's title (`.lp-fp__tw h1`) in the regular weight Nextcloud gives headings, while the
mounted title widget draws it bold (`.lp-title-widget__title`, 700). The bold text is wider, so the browser counted the
mounted heading as a new, larger paint and the page's first useful content moved from the shell's paint (~300-340 ms)
to the mount (~780-940 ms) on boards whose largest text is the title (Zuiddrecht: Hanneke's "Management information").
The heading also visibly switched from regular to bold when the page mounted.

## What

The shell's title rule names the same weight as the title widget's (700), so the mounted heading paints the same box
as the shell's. A test keeps the two weights equal.
