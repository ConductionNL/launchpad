# The zuiddrecht story's role users start on their own pages

## Why

The zuiddrecht demo measures its role boards with compdiff: LpDepartment as `marieke`, LpManagement1440 as `hanneke`
and LpIntranet1440 as `communicatie`. None of them starts on the page their board draws. Their primary group resolves
to `medewerkers` (or the `default` sentinel), so the organisation's Vandaag start page wins over their own dashboard
(REQ-DASH-018). The guard therefore measured the Vandaag start page against three boards it does not draw, and every
change to that start page (#2872 brand tiles, #2888 reader's language) moved their counts: zuiddrecht's pixel guard
went red on 1 Dec 2026 (LpDepartment high 15 -> 17, LpIntranet1440 20 -> 23, LpManagement1440 22 -> 25).

## What changes

- Data only: `data/demo-seed/zuiddrecht-boards.json` makes each role page the chosen start dashboard of its user with
  the seed's existing `defaultFor` key, as `kvk-boards` does for its cast (kvk-boards-role-start): Team Vergunningen for
  `marieke`, Management information for `hanneke`, the Zuiddrecht intranet for `communicatie`.

No PHP or JS changes. The start page layout itself stays as board LpToday draws it.
