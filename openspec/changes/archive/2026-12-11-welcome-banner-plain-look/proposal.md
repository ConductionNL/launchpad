# Proposal: welcome-banner-plain-look

## Why

Two boards draw the welcome banner differently. LpIntranet ("Welkom") draws the brand colour running from deep to light
with a skyline along its foot, a 30px greeting; launchpad's banner styles follow it. LpToday draws it plain: one deep
brand colour with an edge of the same colour, no skyline, the text 20px in and centred, a 13px kicker, a 24px greeting
and a 14px line. Live, Today showed LpIntranet's look (compdiff LpToday "Good morning, Pieter": 8-9 flags, crop
mismatch 67.9%). As with the active-filters card (coordinator decision 8 Dec 16:21:38Z (1)), a per-placement option
serves both boards.

## What changes

- A welcome banner placement MAY set `content.bannerLook: "plain"` (the default stays LpIntranet's look). The card then
  wears LpToday's plain look.
- zuiddrecht seed: Today's welcome banner sets it.

## Impact

`src/utils/welcomeBanner.js` (`isPlainBanner`), `src/components/WidgetWrapper.vue` (class
`launchpad-widget--banner-plain`), `src/styles/workspace.css`, `data/demo-seed/zuiddrecht-boards.json`.
