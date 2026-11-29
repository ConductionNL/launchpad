# Design: admin-security-tab

## Where it lands

`AdminSettings.vue` gains one tab panel, `AdminSecurityTab.vue` under `src/components/admin/tabs/`, which mounts the
existing card components in the board's order: `AllowedSitesSettings`, `DiscoverableServicesSettings`,
`AppCatalogueTab`, `TileLaunchSettings`, `EmbedsTab` (tokens), `EmbedTelemetryToggle` and the office networks card.
The components keep their stores and endpoints; General and Controls stop mounting them. `AdminTabs::TABS` gains
`security` after `sharing`; `FOLDED_TABS` maps `embeds` and `app-catalogue` to `security`.

## Decisions

- D1. One setting, `allowed_sites_mode` (`allowedSitesMode` in the API), values `all`, `none`, `list`. Stored next to
  `allowed_sites`; the list is kept in every mode, so switching to `list` and back loses nothing.
- D2. Default by install, not by data. A fresh install reads `all` because the key is absent and the default is `all`.
  A repair step in `<post-migration>` writes `list` when the key is absent, so an upgraded install keeps its
  behaviour, including an empty list that admits nothing. The step is idempotent and never overwrites a stored mode.
- D3. One decision point. `AllowedSitesService::permits($url, $purpose)` answers for the mode: `none` is false, `list`
  is today's check, `all` is true for an `http(s)` URL with a host. `HostAllowList::permits()` keeps admitting its
  own per-feature key in every mode, so a host an administrator typed before the merge keeps working.
- D4. The guard is separate from the list. `UrlSafetyValidator` becomes the one egress guard for every server-side
  request Launchpad makes to an author-entered address (live tiles, health pings, calendar and news feeds, the
  framability probe of `IframeService::checkFramable`, services to discover): resolve every A and AAAA record, refuse
  when any is private (RFC 1918, fc00::/7), loopback, link-local (169.254/16, fe80::/10), the metadata addresses
  (169.254.169.254, fd00:ec2::254), unspecified or multicast; connect to a checked address (Guzzle `curl` resolve
  option) so a second lookup cannot answer differently; follow no redirect automatically and re-run the guard on each
  hop, five hops at most. The guard runs in every mode. In `list` mode a listed host that resolves privately is still
  refused: the administrator allows intranet hosts by listing them, but the server reaches them only when the
  deployment sets `allowed_sites_reach_private` (an `occ config:app:set`, no UI), which is the escape hatch for a
  genuine intranet API. ADR-067 names the fleet egress guard; until it ships, this class is it.
- D5. CSP follows the mode. `CspListener` adds the listed hosts in `list` mode as today; in `all` mode it adds the
  scheme source `https:` to `frame-src` and `img-src` on Launchpad pages only; in `none` mode it adds nothing. The
  listener never adds `*` and never touches other apps' pages (REQ-IFRAME-003).
- D6. The widget says why. Every consumer that refuses a URL answers one of three reasons in its error payload:
  `blocked-none` (the mode allows no websites), `blocked-list` (the host is not on the list for this purpose) and
  `blocked-private` (the address is private or local). The widget frame renders the matching sentence in the
  reader's language, with the host, and a line that an administrator changes this under Security. The three texts
  live in one place (`src/utils/allowedSites.js`) so every widget says the same thing.
- D7. External image hosts is folded, not deleted. The card leaves Controls; `GET`/`PUT /api/admin/image-hosts` stays
  one release as an alias that reads and writes the allowed websites with purpose Embed, then goes. The repair step
  of `allowed-websites-list` already merged the stored hosts.
- D8. The Security tab is drawn in the one pattern of REQ-ADM-037: the mode is a row of three radios with a hint each;
  under it, in list mode only, the table Website, Purpose, Remove, the add form (Website, Purpose, Add) and one Save.
  Services to discover and Program and sign-on tiles keep their tables and add forms; Embed tokens is a list card
  with New embed token, opening the existing dialog; Embed usage and Office networks are switch and text area cards
  with their own Save.
- D9. Anchors. `#security` is the tab; `#embeds` and `#app-catalogue` open Security scrolled to their card;
  `/apps/launchpad/admin/embeds?embedType=...` keeps its pre-selection through the redirect (REQ-ADM-032). No other
  fragment moves.

## Risks

- `all` mode opens `frame-src` and `img-src` to every https host on Launchpad pages. That is the decision; the hint
  under the radio says so and the default is reversible in one click.
- Pinning the connection to the resolved address needs the Guzzle `curl` options through `IClientService`; when
  Nextcloud's client drops them, the fallback is a second resolve after the response and a refusal when it differs,
  which the unit tests must cover both ways.
- e2e specs that find Allowed websites, Services to discover or Embeds on `#general` move to `#security`.
