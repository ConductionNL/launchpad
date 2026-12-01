# Design: announcement-card-article

Stretched-button pattern: the card is `position: relative`, the title button's `::after` is `inset: 0`. The title
button resets Nextcloud's button styling with `all: unset` and keeps the 16px/500 title type; keyboard focus draws an
outline on the `::after`, so the ring follows the card's edge. Hover underlines the title as before.
