# Proposal: kvk-team-today-order

## Why
Board kvk/LpTeamLead "Team vandaag" lists Sanne, Yusuf, Iris, Petra, Lotte, Noor and Thomas, each with a short line
("frontoffice · balie 2", "backoffice", "UBO-register", ...). Live the widget lists kvk-medewerkers by display name
(Bas Wolters and Esmée Vos of the KCC first) with the profile role, the field the header's role line reads.
Coordinator fix list kvk 20261203-0634.

## What changes
kvk-boards seed only (configuration):
- Team vandaag `content.order` names the board's seven in the board's order (nextcloud-vue CnPeopleWidget
  `content.order`, ConductionNL/nextcloud-vue kh/people-chosen-order); `limit` 7 then shows exactly them, and the
  presence line keeps counting all eleven.
- `showFields` shows the organisation line (the kvk cast's department, openregister kh/kvk-team-today-roster) instead
  of the role.
