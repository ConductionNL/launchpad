# Design: announcements-marked-rows

- The option name mirrors nextcloud-vue CnNcWidgetWidget `content.itemLayout: 'marked'` so a manifest author uses one
  word for one look across list widgets.
- The row's text moves into a wrapper span in every layout; in the default layout the wrapper is the same column with
  the same 2px gap, so the default renders as before.
- Colour through a CSS variable set by placement `styleConfig.cssVars`: no colour in code, theming stays with the set.
- Only the compact display reads the option; `full` and `cards` ignore it.
