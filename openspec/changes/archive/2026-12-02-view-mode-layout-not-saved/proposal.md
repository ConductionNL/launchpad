# A layout the grid reports outside edit mode is not saved

## Why
On the kvk KCC page (a group dashboard opened by its address, the viewer may not edit it) every load showed
"De indeling kon niet worden opgeslagen." twice. The cards on that page keep their content's height
(`content.sizeToContent`); the grid measures them and reports the measured layout, and launchpad wrote every
report to the dashboard's endpoint, which refuses a viewer. Even for an owner, saving that report overwrites the
authored layout with a measured one.

## What changes
- Views handles the grid's `layoutChange` through `onGridLayoutChange`: outside edit mode it saves nothing. The grid
  cannot be dragged outside edit mode, so nothing a user arranged is lost; the keyboard move panel saves through its
  own path as before.

No option: this is a bug fix and neutral for every demo (Zuiddrecht, La Frankendesk) and every user.
