# Design
A group dashboard has no owner, so the seed cannot give it shares (`DemoSeedDashboards::replaceShares` returns early).
The existing seed pattern for a page with two audiences is a personal page with shares (zuiddrecht LpDepartment). The KCC
colleague esmee.vos owns it; group kvk-kcc keeps add_only; sanne.verhoeven gets view_only. No code changes.
