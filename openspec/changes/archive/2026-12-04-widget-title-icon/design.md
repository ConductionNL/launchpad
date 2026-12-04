# Design
`CnDashboardIcon` is the library's renderer for the dashboard icon convention, already used for tiles and template
icons, so a placement icon takes the same values as a dashboard or tile icon. `titleIconPosition="left"` is passed
always; the slot only renders when `titleIcon` is set, so existing cards are unchanged.
