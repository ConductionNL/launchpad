---
kind: spec
depends_on: []
chain: []
---

# Proposal: allowed-websites-mode

## Why

Ruben's review of 29 November 2026, launchpad item 65 (screenshot of the admin block "Allowed websites"): the block is
only a list, so on a new install every embedded page, outside image, live tile, health ping and calendar feed is
refused until an administrator types hosts in. Ruben decided: the block gets a mode, **Allow all**, **Allow none** or
**Only this list**; a new install starts on Allow all; an existing install keeps its list (mode Only this list) on
upgrade. Allow all must never let a server-side request reach the server's own network (private, loopback or
link-local addresses: SSRF), and a widget that points at a site the mode refuses says why.

## What changes

In `admin-settings`:

- **REQ-ASET-022 (added)**: the mode of the allowed websites (`allowed_sites_mode`: `all`, `none`, `list`), shown as a
  choice above the list in the Allowed websites block. New install: `all`. Upgrade (no stored mode): `list`. The list is
  kept whatever the mode, so switching back to Only this list restores it. The mode covers both purposes (Embed and
  Fetch) and the per-feature lists merged into it (REQ-ASET-021); it does not cover lists that are no allowed-websites
  list (the scheduled-export delivery hosts, Services to discover).
- **REQ-ASET-023 (added)**: under Allow all, a server-side request (live tile, health ping, calendar feed, the
  embed framing probe) is only made to a host whose every resolved address is public; a private, loopback, link-local,
  unique-local, carrier-grade NAT or reserved address, an IP literal of one, or a host that does not resolve is refused
  with reason `private_address`. Hosts an administrator puts on the list under Only this list keep working as before
  (an intranet host on the list is the administrator's explicit choice).
- **REQ-ASET-024 (added)**: the widget side says why: a refused URL carries one reason, `sites_none` (the
  administrator allows no outside websites), `host_not_allowed` (not on the list) or `private_address`, and the widget
  form and the widget show the matching sentence.

In `iframe-embed-widget` and `image-widget`:

- **REQ-IFRAME-003 (modified)** and **REQ-IMG-006 (modified)**: under Allow all, LaunchPad pages add the scheme source
  `https:` to `frame-src` and `img-src` (never `*`, never `http:`); under Allow none they add no host from the
  allowed websites.

## "Allowed apps"

Ruben asked for the same mode on an allowed apps list "if it exists". LaunchPad has no allow-list of apps; the nearest
list, Services to discover (REQ-TILE-044), is a list of addresses LaunchPad itself probes on the server's own network.
An Allow all there would mean probing every address, which is what REQ-ASET-023 forbids, so it gets no mode.

## Boards

The mode is a three-option choice at the top of the existing Allowed websites card (board LpBeheerAlgemeen); item 66
moves the card to a Security tab with its own board (LpBeheerBeveiliging). Board follow-up: draw the mode choice on
LpBeheerAlgemeen (and on LpBeheerBeveiliging when item 66 draws it).
