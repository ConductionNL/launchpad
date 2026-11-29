# Tasks: admin-security-tab

Spec only. The build is one change per group below after this change and board `LpBeheerBeveiliging` are merged, after
the tabs of `admin-sections-one-pattern`.

- [x] 1. Tab and anchors (REQ-ADM-032, REQ-ADM-036, REQ-ADM-039): `security` in `AdminTabs::TABS` after `sharing`,
      `embeds` and `app-catalogue` folded into it, `AdminSecurityTab.vue` mounting the cards in the board's order,
      General and Controls no longer mounting them, `/apps/launchpad/admin/embeds?embedType=...` landing on the Embeds
      card with its pre-selection. Verify: Vitest on the tab list and fragment mapping; Playwright opens `#security`,
      `#embeds` and `#app-catalogue` and asserts the tab, the card in view and the absence of the cards on `#general`
      and `#controls`.
      (`AdminSecurityTab.vue` mounts Allowed websites, Services to discover, App catalogue, Program and sign-on tiles,
      Embed tokens, Embed usage and the new `OfficeNetworksSettings.vue` card, which stores on its own Save; General and
      Controls no longer mount them. External image hosts stays on Controls until task 4 folds it. The e2e specs that
      opened these cards on General or Controls open Security; not run live.)
- [x] 2. Mode (REQ-ASET-021): `allowedSitesMode` in `GET`/`PUT /api/admin/settings`, default `all`, the repair step
      that writes `list` on upgrade, `AllowedSitesService::permits()` answering per mode, the radios on the card and the
      list shown in list mode only. Verify: PHPUnit on the service per mode and on the repair step (fresh, upgraded,
      stored mode untouched); Vitest on the card; Playwright switches the mode and sees the list appear and go.
      (launchpad#2680 by the cloud lane, finished locally: `allowed_sites_mode` read by `AllowedSitesService::mode()`
      (unset reads `list`, so an upgraded install keeps its list) with an install repair step that writes `all` on a
      fresh install, which gives the same defaults D2 asks for; `GET`/`PUT /api/admin/allowed-sites` carry `mode`
      and `GET /api/admin/settings` returns `allowedSitesMode`; the card's radios, the table in list mode only and
      one Save. Left: the Playwright mode switch, nightly.)
- [x] 3. Egress guard (REQ-ASET-022): `UrlSafetyValidator` as the one guard for every server-side request to an
      author-entered address, every resolved address checked, connection pinned, redirects re-checked, the
      `allowed_sites_reach_private` escape hatch. Verify: PHPUnit with a stub resolver for each refused range, for a
      host with one public and one private address, for a redirect to a private address, and for the escape hatch.
      (Part 1: `EgressGuard` resolves every A and AAAA address and refuses private, loopback, link-local, metadata,
      shared, multicast and reserved ones, IPv4-mapped IPv6 included, with reason `blocked-private`; the
      `allowed_sites_reach_private` hatch applies only when the mode is not Allow all. `NoRedirectGet` runs it before
      the connection opens and passes `allow_local_address` to Nextcloud's client, which pins the checked address and
      refuses local ones again at connect time; it follows no redirect, so a 302 to a private address is never
      reached. Live tiles and health pings use it; `UrlSafetyValidator::isSafe` (news, calendar and feed refresh)
      shares its rule for what is public. Part 2: the framability probe runs the guard in every mode and follows no
      redirect. Not done: services to discover, which REQ-TILE-044 and the board draw on `localhost` on purpose, so
      the guard would break them; that needs a spec decision. The refusal `reason` travels as the older codes, which
      the frontend maps onto the three reasons. Part 3, decision 29 Nov: services to discover ask through the same
      guarded GET, and the guard exempts exactly the addresses on the administrator's list, so an address that is not
      on it is refused before a request is sent; the exemption is in REQ-ASET-022.)
- [x] 4. CSP (REQ-IFRAME-003, REQ-IMG-006): `CspListener` per mode, `https:` in `all`, listed hosts in `list`, nothing
      in `none`, never `*`, Launchpad pages only; External image hosts card gone, the image-hosts routes as an alias of
      the Embed list. Verify: PHPUnit on the listener per mode; Playwright reads the CSP header of a dashboard page.
      (launchpad#2722: the External image hosts card and its API helpers are gone; the image hosts were merged into
      the allowed websites with purpose Embed by the repair step of `allowed-websites-list`. This PR, from
      launchpad#2680: `CspListener` adds `https:` to `frame-src` and `img-src` under Allow all and no host under Allow
      none, PHPUnit per mode. Then `GET`/`PUT /api/admin/image-hosts` became the alias of the Embed list:
      `ImageHostService::setEmbedHosts()` replaces the Embed hosts and keeps Fetch, and an entry with a scheme, path,
      port or space is refused with 400 naming it.)
- [x] 5. Widget-side message (REQ-ASET-023, REQ-IFRAME-002): the three reasons in the error payloads of the embedded
      page, image, live tile, health ping and calendar widgets, the one set of texts, the frame rendering them.
      Verify: Vitest on the texts per reason; Playwright places an embedded page on a blocked host in `none` and `list`
      mode and reads the sentence.
      (Part 1, frontend: `blockedReason()` / `blockedMessage()` in `src/utils/allowedSites.js` hold the three texts and
      read `reason` or the older codes `host_not_allowed`, `sites_none`, `private_address`; the embedded page widget
      renders the sentence and the Security line, and the embedded page form, the live tile form and the tile health
      ping field show them at save time. Part 2: the server sends the three codes: the refusal constants are
      `blocked-none`, `blocked-list` and `blocked-private`, the framability probe answers them as `reason`, and the
      embedded page, live tile and health ping validation answers carry `reason` next to their `errors`. Render
      paths: a live tile on a refused website answers `{reason, host}` without a value and shows the sentence; the
      calendar and news answers list each refused feed under `blocked` (`BlockedSiteReason`), and the widgets show
      one sentence per feed; an image the page's `img-src` refuses says why through `ImageHost`, from the
      `imageSites` initial state of the workspace (public share, kiosk and embed pages keep the image's own
      fallback). All through `BlockedSiteNotice.vue`. The Playwright run on a blocked host is nightly.)
- [x] 6. Translations of every string of the board and the three messages (en, nl, every shipped locale).
      (en and nl with the build PRs; de, fr, es and it with launchpad#2728, machine quality. The other European
      locales of `check:l10n-parity` fall back to English, as for admin-sections-one-pattern task 6.)
- [x] 7. Pixel pass of `#security` against `LpBeheerBeveiliging` and of `#general` and `#controls` against their
      boards, then archive and sync the deltas into `admin-settings`, `iframe-embed-widget`, `image-widget` and
      `tiles`.
      (29 Nov, own sandbox stack, 1440 wide, Dutch. `#security` shows the board's seven cards in its order. Fixed in
      this pass: App catalogue is a card of the grid (its anchor sat on a wrapper, so the board look drew no card)
      with small h3 sub-headings and the full width, and Embed tokens is one card with the description and no second
      "Embed tokens" heading. `#general` and `#controls` hold their cards and no Security card. Known differences:
      the add forms of Services to discover and Program and sign-on tiles stack their fields where the board puts
      two side by side, and Embed tokens and App catalogue list rows instead of the board's tables. Then archived,
      deltas synced by REQ id (the change renames REQ-ADM-032 and REQ-ASET-021, so a sync by header would miss
      them): admin-settings 27 requirements after both changes, iframe-embed-widget 5, image-widget 15, tiles 38.)
