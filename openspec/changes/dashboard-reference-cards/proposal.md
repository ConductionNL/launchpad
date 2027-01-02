# Launchpad links show reference cards

## Why
A Launchpad dashboard link pasted in Talk, Text, Deck or a decidiq agenda item shows as a bare link or an OpenGraph
preview of the login page. Decidiq's agenda items (ConductionNL/decidiq#3660) link to dashboards and need a card, and a
"No access" state for readers the dashboard is not shared with. Story: ConductionNL/launchpad#5368, epic
ConductionNL/.github#1452.

## What changes
- **`LaunchPadReferenceProvider`**: Launchpad's own `IReferenceProvider`, with no dependency on OpenRegister. It
  resolves the workspace hash `/apps/launchpad/#dashboard/<uuid>` (optionally `;widget=<id>`) and the manifest route
  `/apps/launchpad/dashboards/<id>`, both with and without `/index.php`, to a card: the dashboard's name, a line naming
  its owner or group, and Launchpad's icon.
- **"No access"**: a dashboard the viewer may not see and one that does not exist resolve to the same neutral
  `conduction-no-access` card.
- **Smart Picker**: a "Launchpad" entry backed by the existing `launchpad` unified search provider.
- **Public pages**: the card only for a dashboard with an active public link without a password.
- **Cache**: per viewer (per share token in public), one prefix per dashboard, dropped when the dashboard is saved,
  deleted, its shares change or a public link is created or revoked.

This change adopts the fleet contract "Standalone fleet apps follow the same reference contract", whose canonical home
is ConductionNL/openregister `openspec/changes/app-route-references/specs/app-route-references/spec.md`.

## Out of scope
A reference widget that renders `conduction-no-access` differently from Nextcloud's default card; OpenRegister
registers that one (task 1.8 of `app-route-references`). Dashboard slug paths are not matched.
