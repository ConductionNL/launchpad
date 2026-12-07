# new-colleagues-picture

## Why
Board LpToday (baarn) draws each new colleague as a framed picture placeholder; live drew a solid initials pill, so
compdiff read the rows as pill + title (New colleagues firstRowInsetLeft 79 vs 19).

## What changes
- zuiddrecht seed, the two "New colleagues" placements (Today and Intranet Zuiddrecht): `content.listAvatar: "picture"`
  (nextcloud-vue#3096: the initials drawn as an image named "Picture of <name>", frame from CSS variables with neutral
  defaults; thematiq baarn section 15 sets the Baarn frame).
- Lock bump of @conduction/nextcloud-vue to the first -dev carrying #3096 in the same PR (an older nextcloud-vue falls
  back to profile images for an unknown listAvatar).
