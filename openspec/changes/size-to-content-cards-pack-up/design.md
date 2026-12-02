# Design
No new option: packing is what a size-to-content card needs to close up, so the existing `content.sizeToContent` flag
turns it on for its dashboard. Edit mode keeps `float: true` so authoring behaves as before (cards stay where they are
dropped). CnDashboardGrid rebuilds itself when `wantsRowSplit` (`!editable && !float && hasFitCell`) changes, so
placements arriving after mount, and leaving edit mode, take effect without a reload.
