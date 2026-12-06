## ADDED Requirements

### Requirement: The allowed websites have a mode (REQ-ASET-022)

The Allowed websites block (REQ-ASET-021) SHALL start with a choice of three modes: **Allow all** ("Alles toestaan"),
**Allow none** ("Niets toestaan") and **Only this list** ("Alleen deze lijst"), saved with the block's Save as the
admin setting `allowed_sites_mode` (`all`, `none`, `list`). Allow all SHALL allow every `https` host for both purposes,
within REQ-ASET-023. Allow none SHALL refuse every outside host for both purposes, the hosts on the list and on the
merged per-feature lists included. Only this list SHALL behave as REQ-ASET-021 describes. The list SHALL be kept in
every mode, so switching back to Only this list restores it; under Allow all and Allow none the list SHALL be shown
greyed with a hint that it applies only under Only this list.

A new install SHALL start on Allow all. An install that has no stored mode (every install from before this
requirement) SHALL read Only this list, so an upgrade changes nothing. An unknown stored value SHALL read Only this
list. The mode SHALL apply only to the allowed websites and the per-feature lists merged into them; other host lists
(scheduled-export delivery hosts, Services to discover) SHALL keep their own rules.

#### Scenario: A new install embeds without a list

- **GIVEN** a new install of LaunchPad and an empty list
- **WHEN** an author places an embedded page from `https://app.powerbi.com/...`
- **THEN** the widget saves and renders
- **AND** the Allowed websites block shows Allow all chosen

#### Scenario: An upgrade keeps the list

- **GIVEN** an install from before this requirement whose list holds `app.powerbi.com` with Embed
- **WHEN** the app is upgraded
- **THEN** the block shows Only this list chosen with `app.powerbi.com`
- **AND** an embedded page on `www.example.com` is refused as before

#### Scenario: Allow none refuses a listed host

- **GIVEN** the list holds `kcc-api.zuiddrecht.nl` with Fetch and the mode is Allow none
- **WHEN** an author configures a live tile on `https://kcc-api.zuiddrecht.nl/wachttijd`
- **THEN** the tile is refused
- **AND** switching back to Only this list lets the tile save again without retyping the host

### Requirement: Allow all never reaches the server's own network (REQ-ASET-023)

Under Allow all, every server-side request LaunchPad makes to an outside host (live tiles, health pings, external
calendar feeds, the embedded page's framing check) SHALL first resolve the host and SHALL only be made when the host is
not an IP literal of, and every address it resolves to (A and AAAA) is not, a private (10.0.0.0/8, 172.16.0.0/12,
192.168.0.0/16), loopback (127.0.0.0/8, ::1), link-local (169.254.0.0/16, fe80::/10), unique-local (fc00::/7),
carrier-grade NAT (100.64.0.0/10), unspecified or otherwise reserved address. A host that does not resolve SHALL be
refused. A refused request SHALL carry the reason `private_address` and SHALL NOT be made. A host that is on the list
under Only this list SHALL NOT be subject to this check: listing it is the administrator's explicit choice.

#### Scenario: A live tile on the metadata address is refused

- **GIVEN** the mode is Allow all
- **WHEN** an author configures a live tile on `http://169.254.169.254/latest/meta-data`
- **THEN** the tile is refused with reason `private_address`
- **AND** no request reaches `169.254.169.254`

#### Scenario: A public name that resolves inward is refused

- **GIVEN** the mode is Allow all and `intranet.example.com` resolves to `10.1.2.3`
- **WHEN** a health ping on `https://intranet.example.com/status` runs
- **THEN** the ping is refused with reason `private_address`

#### Scenario: A listed intranet host keeps working

- **GIVEN** the mode is Only this list and the list holds `intranet.example.com` with Fetch
- **WHEN** a health ping on `https://intranet.example.com/status` runs
- **THEN** the ping is made

### Requirement: A refused website says why (REQ-ASET-024)

A URL that the allowed websites refuse SHALL be refused with one reason: `sites_none` when the mode is Allow none,
`host_not_allowed` when the mode is Only this list and the host is not on it for the purpose, `private_address` under
REQ-ASET-023. The embedded page form, the live tile form and the embedded page widget SHALL show the sentence for the
reason: "Your administrator allows no outside websites." for `sites_none`, "The host {host} is not on the allowed
websites list." for `host_not_allowed`, and "{host} is on this server's own network, which widgets may not reach." for
`private_address`.

#### Scenario: The embed form names the mode

- **GIVEN** the mode is Allow none
- **WHEN** an author enters `https://app.powerbi.com/x` in the embedded page form
- **THEN** the form shows "Your administrator allows no outside websites."

#### Scenario: A placed embed says why after the mode changes

- **GIVEN** an embedded page on `app.powerbi.com` and the mode then set to Allow none
- **WHEN** a reader opens the dashboard
- **THEN** the widget shows "Your administrator allows no outside websites." instead of the page
