# Tasks: allowed-websites-mode

Spec first (this PR), then the build.

Superseded by `admin-security-tab` (archived the same day), which carries the mode as REQ-ASET-021 to REQ-ASET-023
and builds the open tasks below. Archived on 29 Nov 2026 without syncing its spec: its REQ-ASET-022 to REQ-ASET-024
ids clash with admin-security-tab's (coordinator decision 29 Nov).

- [x] 1. Mode (REQ-ASET-022): `AllowedSitesService::mode()`/`setMode()` on `allowed_sites_mode` (unset reads `list`),
      an install repair step that writes `all` on a fresh install, `HostAllowList::permits()`/`hosts()` and
      `AllowedSitesService::permits()` follow the mode for a list with a purpose; `GET`/`PUT /api/admin/allowed-sites`
      carry `mode`. Verify: PHPUnit per mode and purpose, install vs upgrade.
- [x] 2. CSP (REQ-IFRAME-003, REQ-IMG-006 modified): `CspListener` adds `https:` to `frame-src` and `img-src` under
      Allow all, no allowed-websites host under Allow none. Verify: PHPUnit on the policy per mode.
- [x] 3. SSRF guard (REQ-ASET-023): a `PublicAddressGuard` (IP literal and every A/AAAA record public) applied to
      every server-side request admitted by Allow all; refusal reason `private_address`. Verify: PHPUnit on 127.0.0.1,
      10/8, 172.16/12, 192.168/16, 169.254/16, 100.64/10, ::1, fc00::/7, fe80::/10, a public address, an unresolvable host.
- [ ] 4. Admin block (REQ-ASET-022): the mode choice above the list in `AllowedSitesSettings.vue`, list shown greyed
      with a hint under Allow all / Allow none, saved with Save. Verify: Vitest.
- [ ] 5. Widget side (REQ-ASET-024): the reason codes reach the embed form, the live tile form and the embed widget,
      each with its sentence. Verify: Vitest on the messages; PHPUnit on the codes.
- [ ] 6. Translations (en, nl, every shipped locale) of every new string.
- [ ] 7. e2e `tests/e2e/allowed-websites-mode.spec.ts`: switch the mode, an embed on an unlisted host saves under Allow
      all and is refused with its sentence under Allow none; live check, then archive and sync the deltas.
