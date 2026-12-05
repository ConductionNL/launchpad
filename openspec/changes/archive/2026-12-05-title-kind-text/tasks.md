# Tasks
- [x] 1.1 titleContent keeps kindText
- [x] 1.2 TitleWidget draws kindText as the chip in description mode
- [x] 1.3 kindText is a translatable path (widget-text-paths.json, widgetRegistry)
- [x] 2.1 zuiddrecht seed: Permits team title in description mode with kindText; nl strings
- [x] 3.1 vitest: titleWidget.spec, TitleWidget.spec

Verified live 5 Dec (done-launchpad): NC 34.0.6 + PostgreSQL 16 (APCu + Redis), launchpad development 14a29c67 + this PR, OpenRegister main fcffde7d, thematiq development d918fe5 (set zuiddrecht), `launchpad:demo:load --seed zuiddrecht-boards`, marieke (teamlead row), compdiff design-system 291a78e LpDepartment --lang en --ds zuiddrecht: the chip reads "Department dashboard · shared by Marieke Jansen" where the greeting was. Title titleY 118.5 -> 95.5 (board 96) once the seed's title carries blockOffset -23 (the board draws an 83 px header; the grid cell is 2 rows = 120 px with the text centred). LpDepartment high 11 -> 8 against the zuiddrecht baseline. Left: subtitle gap 5.6 vs 17.5 (the shared title widget's 4 px row gap, board LpTitleWidget; LpDepartment draws the old page-header rhythm), the chip icon (computed personal icon, board draws group: decision to confirm in #3529), and tiles/rows the sandbox has no app for (TOPdesk, Council information, Talk: medium 6 vs 4).
