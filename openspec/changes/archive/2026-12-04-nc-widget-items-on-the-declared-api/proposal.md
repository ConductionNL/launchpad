# Proposal: nc-widget-items-on-the-declared-api

## Why

A board that shows a Nextcloud widget as a list (`CnNcWidgetWidget`) asked the
items API v2 and, when v2 had no entry for the widget, v1 after it: one wasted
request and a serial wave at the end of the board for every widget that only
v1 serves, such as the Recommendations app's "Recommended files". The widget
catalogue launchpad already loads says which versions each widget serves
(`itemApiVersions`), but the bridge left it out of `OCA.Dashboard.widgets`.

## What

`widgetBridge.setWidgetMetadata` passes `itemApiVersions` on with the title and
icon, so nextcloud-vue's `CnNcWidgetWidget` (nextcloud-vue change
`nc-widget-declared-item-api`) asks only the API the widget serves.
