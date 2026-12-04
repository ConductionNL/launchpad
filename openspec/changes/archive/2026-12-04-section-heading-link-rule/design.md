# Design

The title and the link share a flex row (`space-between`, baseline) inside the existing column, so the description
line and the bottom alignment stay as they are. The colours are CSS variables named `--cn-widget-*` because
CnWidgetWrapper only forwards `styleConfig.cssVars` with that prefix. The link target is plain configuration; the
widget form does not edit it yet (seed and API only).
