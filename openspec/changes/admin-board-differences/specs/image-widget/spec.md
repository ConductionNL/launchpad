# Delta: image-widget

## MODIFIED Requirements

### Requirement: REQ-IMG-006 External image hosts are allow-listed by an administrator

An image widget MAY name an external `http(s)` URL, but the browser loads it only when the allowed websites and their
mode admit the host for purpose Embed (REQ-ASET-021): in Only this list mode a host listed with Embed, fail-closed; in
Allow none mode no external host; in Allow all mode every `https` host. There is no separate External image hosts card:
the former `image_allowed_hosts` key was merged into the list by `allowed-websites-list`, and `GET` / `PUT
/api/admin/image-hosts` read and write the hosts with purpose Embed for one release, then go. On Launchpad pages the
`img-src` directive MUST follow the mode the way `frame-src` does (REQ-IFRAME-003): every Embed host as
`https://<host>` in list mode, `https:` in Allow all, nothing in Allow none, never `*`. An entry with a scheme, a path,
a wildcard or a space MUST be refused with 400 and a message naming the entry. The image widget form does not check
hosts itself; the dashboard shows the REQ-ASET-023 sentence in place of a blocked image. Every page that renders a
dashboard MUST carry what image widgets may load from (`imageSites`), so the sentence shows the same way on the
workspace, a public share link, the public start page, a kiosk screen and an embed.

#### Scenario: Allow-listed external image loads

- GIVEN the mode is Only this list and `example.com` is listed with purpose Embed
- WHEN a dashboard with an image widget on `https://example.com/banner.png` renders
- THEN `img-src` contains `https://example.com` and the image loads

#### Scenario: Allow all loads any https image

- GIVEN the mode is Allow all
- WHEN a dashboard with an image widget on `https://cdn.example.net/banner.png` renders
- THEN `img-src` contains `https:` and the image loads

#### Scenario: External image from a host not on the list is blocked

- GIVEN the mode is Only this list and `example.net` is not listed
- AND content `{url: 'https://example.net/photo.png'}`
- WHEN the workspace renders the cell
- THEN the browser MUST refuse the image under the page's `img-src`
- AND the cell MUST show the REQ-ASET-023 sentence for `blocked-list` in place of the broken-image fallback of REQ-IMG-004

#### Scenario: An entry that is not a host name is refused

- GIVEN an administrator saves `https://example.com` as a website
- WHEN `PUT /api/admin/settings` or the alias `PUT /api/admin/image-hosts` handles it
- THEN the response MUST be 400 with a message naming `https://example.com`
- AND the stored list MUST be unchanged

#### Scenario: A blocked image says why

- GIVEN the mode is Allow none
- WHEN a dashboard with an image widget on `https://example.com/banner.png` renders
- THEN no `img-src` source is added and the widget shows "Your organisation allows no websites in widgets" with the
  line about Security

#### Scenario: A blocked image says why on a share link, a kiosk screen and an embed

- GIVEN the mode is Only this list and `example.com` is not listed
- WHEN a dashboard with an image widget on `https://example.com/banner.png` is opened through a public share link, on
  a kiosk screen or in an embed
- THEN the page carries `imageSites` with the mode and the Embed hosts
- AND the widget shows the REQ-ASET-023 sentence for `blocked-list` in place of the broken-image fallback
