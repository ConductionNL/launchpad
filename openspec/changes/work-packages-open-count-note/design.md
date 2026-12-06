# Design

The widget wrapper already shows a note a renderer reports through its `header` event (REQ-WDG-056) and lets it win
over the placement's static `headerNote`. So the widget composes the note itself: `headerNote` (trimmed) + " · " +
`n('launchpad', '%n open', '%n open', count)`, or the count alone without a `headerNote`. It reports once, after a
successful read; a failed, unconnected or not-installed read reports nothing, so the static `headerNote` (if any) stays.
The count is the number listed (bounded by `limit`), which is what the reader sees. No form field: seed and manifest
configuration.
