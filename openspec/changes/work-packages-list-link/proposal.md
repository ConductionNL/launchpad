# A work packages card links to the same list in OpenProject

## Why
Board LpToday (zuiddrecht, also with `&ds=baarn`) ends "My work packages" with a rule and the link "Everything in
OpenProject". Launchpad had no way to draw it: `content.headerLink` needs a fixed `href`, and the OpenProject address
is a setting of the integration (`openproject_instance_url`), different per installation, so a seed cannot write it.

## What changes
- The work packages API answers `listUrl`: the page in OpenProject of the list it read (`<instance>/work_packages`,
  or `<instance>/projects/<project>/work_packages` for scope `project`), only when the instance address is http(s).
- `work-packages` content takes `listLink`, a label (plain or per language, a translatable text path). Once the list
  is read and a `listUrl` exists, the widget reports `{ label, href }` as the card's link.
- WidgetWrapper: a widget may report `link` in its `header` payload; it is the card's foot link when the placement
  sets no `content.headerLink` of its own (REQ-WDG-060). Generic for any widget that knows its own destination.
- zuiddrecht seed: Pieter's Today "My work packages" sets `listLink` "Everything in OpenProject" (nl "Alles in
  OpenProject").

## Impact
Opt-in. Without `listLink` nothing is reported and every card looks as before. Only the zuiddrecht seed (and so the
Baarn style on it) sets it.
