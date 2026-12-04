# Design
WidgetWrapper computes `singleRow` from the placement content and binds it on CnWidgetWrapper. The header note moves
from the `actions` slot to the `title-meta` slot (inside the title group, after the title) when `singleRow` is on; the
outage tag keeps the same slot. Before the nextcloud-vue release the prop is an unknown attribute and harmless.
