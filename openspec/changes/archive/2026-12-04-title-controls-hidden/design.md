# Design

`resolveHeaderActionsTarget` prefers the title widget's dock. Removing the dock would send the controls to the page
title row (an extra row above the band) or let them float, so the title keeps its dock element and hides it with
`display: none` (`lp-title-widget__actions--hidden`). The teleported controls then render nowhere visible.

The editor is unaffected: in edit mode the controls dock into the edit bar, not the title.

Generic: the option is named by what it does and works for any dashboard with a title widget. Trade-off: on such a
page the reader reaches other dashboards through the app menu, not through More; this is a per-dashboard choice of
whoever configures it.
