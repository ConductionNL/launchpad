# Proposal: announcements-exclude-categories

## Why
Board kvk/LpTeamLead shows two news cards: Handelsregister and Facilitair. The team lead reads the same news as team
registratie, so the newest two are Handelsregister and IT; compdiff (reports/kvk/20261201-1759) reports pill
"Facilitair" missing and "IT" extra. The widget can show one category or all, not "all but these".

## What changes
- AnnouncementsWidget: `content.excludeCategories` (array of category names, default empty = today's behaviour).
  Items in those categories are left out before `limit` applies.
- kvk-boards seed, teamleider "Nieuws van KVK": `excludeCategories: ["IT"]`. Registratie and other demos untouched.
