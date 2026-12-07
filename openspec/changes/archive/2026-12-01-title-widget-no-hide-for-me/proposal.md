# The title widget offers no "Hide for me"

## Why
REQ-TTL-003 says the personal layer never hides the title widget, but the reader cog with "Hide for me" still rendered
on it when its placement was not stored with isCompulsory (seeded pages). compdiff counts that cog as a second header
button on board kvk/Dashboard (buttons 2 vs 1).

## What changes
WidgetWrapper `showHideForMe` also refuses a compulsory widget type (the title), whatever the placement flag says.
