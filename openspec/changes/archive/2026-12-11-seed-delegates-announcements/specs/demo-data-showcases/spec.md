# demo-data-showcases Delta: seed-delegates-announcements

## ADDED Requirements

### Requirement: A demo seed can delegate the announcements setting
A seed MAY carry `delegations` with `announcements`, a list of group ids. `demo:load` MUST delegate Launchpad's
announcements setting to each listed group that exists and does not hold it yet, through Nextcloud's admin
delegation (as an administrator would in Administration privileges), so that group's members see the managers'
confirmed count and Manage on an announcement card. A re-run MUST NOT add a delegation twice. No endpoint is widened.
The zuiddrecht seed delegates it to group `communicatie`, as board LpIntranet draws the communications persona.

#### Scenario: The communications persona manages announcements on the intranet
@e2e exclude Unit: phpunit tests/Unit/Service/AnnouncementDelegationTest.php, DemoSeedPublishingTest, DemoSeedIntegrityTest
- GIVEN the zuiddrecht seed is loaded
- WHEN user communicatie opens the Zuiddrecht intranet
- THEN the Woo announcement card shows "N of M colleagues confirmed" and Manage, and `/settings/admin/launchpad` opens
- AND user pieter, who is not delegated, still gets 403 on the receipt counts
