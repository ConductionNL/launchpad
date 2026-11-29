---
kind: spec
depends_on: [admin-sections-one-pattern]
chain: []
---

# Proposal: admin-security-tab

## Why

Ruben's review of 29 November 2026, launchpad items 65 and 66. The settings that decide what a widget or tile may
reach outside the server are spread over two tabs: Allowed websites, Services to discover, Program and sign-on tiles,
Embeds and Office networks on General; App catalogue, Embed usage and External image hosts on Controls. An
administrator who wants to know what Launchpad lets in and out reads two long tabs.

Allowed websites is also an all-or-nothing list: a new install embeds and fetches nothing until an administrator adds
hosts, which is the right default for a municipality but a wall for a first try. Ruben decided: the list gets a mode.
Allow all, Allow none, or Only this list. A new install starts on Allow all; an upgraded install keeps its list and
its behaviour. Allow all never lets the server fetch from private, loopback, link-local or metadata addresses, and a
widget pointing at a blocked site says so on the dashboard.

Boards are canon. Board `LpBeheerBeveiliging` (design-system, after `LpBeheerDelen` in the strip of `LpBeheer`) draws
the Security tab; `LpBeheerAlgemeen` no longer draws Allowed websites.

## What changes

In `admin-settings`:

- **REQ-ADM-032 (modified)** and **REQ-ADM-036 (modified)**: thirteen tabs; Security ("Beveiliging") after Sharing,
  fragment `#security`. `#embeds` and `#app-catalogue` fold into Security instead of General and Controls; the embed
  form's pre-selection survives the redirect.
- **REQ-ADM-037 (modified)**: the Controls scenario loses the three cards that move.
- **REQ-ADM-039 (added)**: the Security tab and its cards, in the order of the board, and what leaves General and
  Controls.
- **REQ-ASET-021 (modified)**: the mode `allowedSitesMode` (`all`, `none`, `list`), its default on a new install, the
  repair step that gives an upgraded install `list`, and the list shown only in list mode.
- **REQ-ASET-022 (added)**: the server-side fetch guard, which runs in every mode: private, loopback, link-local and
  metadata addresses are never fetched, every resolved address is checked, the connection is pinned to the checked
  address, and redirects are re-checked.
- **REQ-ASET-023 (added)**: the widget-side message when a site is blocked, with its three reasons.

In `iframe-embed-widget`: **REQ-IFRAME-002 (modified)** and **REQ-IFRAME-003 (modified)**: the allow-list check and
the `frame-src` contribution follow the mode.

In `image-widget`: **REQ-IMG-006 (modified)**: External image hosts is no longer a card of its own; images follow the
allowed websites (purpose Embed) and the mode.

In `tiles`: **REQ-TILE-044 (modified)**: Services to discover lives on the Security tab. It keeps no mode: Allow all
would mean scanning, which the requirement forbids.

## Not on the boards

The App catalogue is a curated offer, not a restriction (REQ-ACAT-002 adds tiles from it, nothing stops a plain link
tile), so it gets no mode. Sharing keeps public links and the public start page: they are its own tab. Prometheus
metrics and its token stay on Controls as monitoring.

## Scope

Spec only. The build follows as one change per card group once this change and the board are merged, after the
tabs of `admin-sections-one-pattern`.
