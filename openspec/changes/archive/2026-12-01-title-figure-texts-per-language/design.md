# Design

`readerContent(entry, content)` resolves the paths in the registry entry's `translatable`; the server reads the same
paths from `lib/widget-text-paths.json`. Adding the two figure paths to the frontend entry makes both sides equal. The
parity spec (`widgetTextPaths.spec.js`) checks LaunchPad's own types; `title` is one, so it joins the list.
