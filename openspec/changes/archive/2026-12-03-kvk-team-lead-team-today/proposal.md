# KvK team lead: Team vandaag rows

## Why
Board kvk/LpTeamLead draws "Team vandaag" as rows with a filled 32px initials badge, the name 14px at weight 500,
the role 12px muted under it, the presence at the end, 9px above and below each row and 12px between the parts.
The page drew profile pictures with the board look's 15px bold name and 10px row padding.

## What changes
Configuration only, in the kvk story (data/demo-seed/kvk-boards.json, teamleider "Team vandaag"): the people
widget's `listAvatar: "initials"` and its list row variables (nextcloud-vue #2674). No code changes; other demos
and templates are untouched.
