# Design
Both options default off, so Zuiddrecht, La Frankendesk and every user dashboard render as before.
`sizeToContent` reuses CnDashboardGrid's size-to-content cell (GridStack `gs-size-to-content`); the grid keeps
`float`, so the cards below stay on their authored row. Edit mode keeps the authored rows so dragging and resizing work
on a stable grid. `headerTextAsWritten` passes an identity `translate` to CnWidgetWrapper; null keeps the injected
`cnTranslate`.
