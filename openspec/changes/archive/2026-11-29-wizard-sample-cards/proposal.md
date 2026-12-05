---
kind: code
depends_on: []
chain: []
---

# Proposal: wizard-sample-cards

## Why

The done-launchpad lane measured the setup wizard against board `launchpad/LpInstellen` on 28 Nov 2026 (launchpad#2509
brought the wizard frame in line). Step 3 still differs from the board, and the spec says the opposite of the board:

- REQ-WIZ-005 requires step 3 to embed the whole `demo-data-showcases` admin UI (the Demo data tab's showcase grid) with
  a checkbox per package, and to install the checked packages when the admin presses Next.
- Board LpInstellen draws step 3 "Sample dashboards" as one intro line ("Choose samples to see how Launchpad works. You
  can delete them later in the Demo data tab.") and three compact sample cards: Municipal intranet, KCC and Management.
  Each card has its name, one description line, a count line ("4 dashboards · 31 widgets") and either a Load button or,
  once loaded, a green "Loaded" pill on a card with the primary border and the light primary background.

Boards are canon (REVIEW-LAUNCHPAD.md; coordinator 28 Nov 2026 19:40Z), so the spec follows the board.

## What changes

- REQ-WIZ-005 (setup-wizard): step 3 shows the sample cards as drawn. Load installs that sample at once, through the
  existing install endpoint, and turns the card into its Loaded state; Next and Skip step never install anything. A
  sample that is already installed shows Loaded when the step opens. The step no longer embeds the Demo data tab's
  component and has no checkboxes. The Demo data tab keeps its full showcase UI (install, uninstall, every showcase).
- REQ-DEMO-002 (demo-data-showcases): each listed showcase also carries `dashboardCount`, `widgetCount` and
  `wizardSample`, so the card's count line and the choice of cards come from the server, not from the wizard.
- REQ-DEMO-012 (demo-data-showcases, new): the wizard samples are the intranet, KCC and management showcases, in that
  order. A KCC showcase is bundled (queue, live waiting time and knowledge base links, as the board's card describes);
  the intranet and management samples are the existing `zuiddrecht-intranet` and `zuiddrecht-management` showcases.

## Out of scope

- The other wizard steps and the wizard frame (launchpad#2509).
- The Demo data tab (stays as it is).

## Boards

LpInstellen (step 3 of 5).
