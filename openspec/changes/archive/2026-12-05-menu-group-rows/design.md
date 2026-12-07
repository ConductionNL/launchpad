# Design

- Same pattern as REQ-MENU-014 (`linkRows`): a computed `drawsMenuGroupRows` on WidgetWrapper adds a class; the look
  lives in workspace.css under `.cn-look-board` and the class, so a placement without the option and every other
  dashboard look are untouched.
- The chevron is the tree node's own caret button (it still toggles the group). The existing rule hides carets in a
  tree that opens fully; the option shows them again, 16px, in ink.
- The rule under a group is a 2px left border on the children list, which has no radius (the accent-border ban holds).
- Colours are variables only: `--color-main-text`, `--color-border`, the link colour
  `--nldesign-component-link-color` falling back to `--color-primary-element`.
- Not in scope: a group that starts closed while others are open (the board closes "Organisation"). The tree only
  knows `expandedByDefault` for all nodes; a per-item option belongs in nextcloud-vue CnMenuTreeNode.
