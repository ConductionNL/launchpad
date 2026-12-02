# A section heading can carry a link and leave out its rule

## Why
Board kvk/LpStart draws "Snel naar" as a petrol heading with a "Snelkoppelingen aanpassen" link at the right and no
line under it. The section heading widget (REQ-WDG-031) always draws a rule, has no link and is always in the main text
colour. The coordinator's fix list from reports/kvk/20261202-0756 asks for exactly these three changes.

## What changes
- `content.link: {label, href}` on a section heading: a link at the heading's right, on the title's baseline. It needs
  both a label and an href; without them nothing shows.
- `content.showRule: false`: the rule under the heading is not drawn. Its 1px stays, transparent, so the row's layout
  does not move.
- `--cn-widget-section-heading-color` and `--cn-widget-section-heading-link-color` (settable per placement through
  `styleConfig.cssVars`): the title and link colours. They default to the main text colour and the primary element
  colour.
- `data/demo-seed/kvk-boards.json`, dashboard `registratie`: "Snel naar" sets the link, `showRule: false` and the title
  colour `var(--color-primary-element)`.

Left out, nothing changes: Zuiddrecht, La Frankendesk and the other dashboards keep today's heading.
