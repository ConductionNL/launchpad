# Proposal: kvk-mijn-werk-case-type-pill

## Why
Coordinator fixes from compdiff kvk-Dashboard (reports/kvk/20261202-2158): the board's "Mijn werk" rows read
"case type, company" and end in a pill naming the action (Inschrijven, Wijzigen, Uitschrijven). The live rows show the
case title only.

## What changes
Seed data only, on the kvk `kcc` Mijn werk placement:
- `extend: ["caseType"]`, so each row carries its case type;
- the title column `template: "{caseType.title}, {initiatorDisplayName}"`;
- a badge column whose `valueWhen` names the action from the case type (category Inschrijven, the two
  uitschrijving/ontbinding types, the rest of "Wijzigen en uitschrijven").
No code. Takes effect with the nextcloud-vue release that carries #2700 (object-list passes `template`/`valueWhen`).
