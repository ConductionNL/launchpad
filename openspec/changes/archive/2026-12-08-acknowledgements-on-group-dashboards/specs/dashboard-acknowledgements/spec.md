## MODIFIED Requirements

### Requirement: REQ-ACK-002 Forced delivery of unacknowledged mandatory items

The system MUST apply forced delivery to a widget placement with
`requiresAcknowledgement = 1` for which the current user has no receipt at the
current `acknowledgementContentVersion`: the widget MUST show, as its card's
foot row under its content (board LpIntranet), a sign-off button carrying the
`acknowledgementPrompt` text ("I have read this" when the author gave none),
a cross beside it, and the deadline when one is set. The cross is a second
sign-off, not a dismiss: it MUST record the same receipt as the button, so
both count as read. The recipient MUST NOT be able to remove the row by any
means other than acknowledging: no dismiss, close or snooze that skips the
receipt (consistent with `isCompulsory`, which already prevents removal). The
dashboard MUST expose a count of the user's outstanding (unacknowledged)
mandatory items.

#### Scenario: Unacknowledged item asks for a sign-off

- **GIVEN** user "alice" opens a dashboard containing placement `p-integriteitscode` (`requiresAcknowledgement = 1`, `acknowledgementContentVersion = 1`) for which she has no receipt
- **WHEN** the dashboard renders
- **THEN** the card MUST show its content and, under it, a sign-off button with the `acknowledgementPrompt` text and a cross beside it
- **AND** a click on the cross MUST record the same receipt as the button
- **AND** the widget MUST NOT offer any dismiss / close / snooze affordance that bypasses acknowledgement
- **AND** the dashboard MUST report an outstanding-acknowledgements count of at least `1`

#### Scenario: Already-acknowledged item renders normally

- **GIVEN** user "alice" has a receipt for `announcementKey` `ak-1` at `acknowledgementContentVersion = 1`
- **WHEN** she reopens the dashboard and the placement is still at version `1`
- **THEN** the widget MUST render its normal content with no forced-delivery prompt
- **AND** the outstanding-acknowledgements count MUST NOT include this item

#### Scenario: Deadline is presented but does not auto-acknowledge

- **GIVEN** placement `p-integriteitscode` with `acknowledgementDeadline = 2026-08-01` and the current date is `2026-08-02`
- **WHEN** an unacknowledged user opens the dashboard
- **THEN** the prompt MUST still require an explicit sign-off (a passed deadline MUST NOT auto-acknowledge)
- **AND** the item MUST be reportable as overdue in the read-receipt report (REQ-ACK-004)

#### Scenario: A copy kept after leaving the audience is not pending

- **GIVEN** user "alice" holds a copy of announcement `ak-1`, whose template routes to group "sociaal-domein", and she is no longer a member of that group
- **WHEN** her outstanding items are listed
- **THEN** `ak-1` MUST NOT be listed and MUST NOT count toward the outstanding-acknowledgements count
- **AND** no blocking prompt MUST be shown for it, since she can no longer acknowledge it (REQ-ACK-003)

### Requirement: REQ-ACK-003 Record an idempotent acknowledgement receipt

When a recipient acknowledges, the system MUST persist a receipt
`(announcementKey, userId, contentVersion, acknowledgedAt)` in the local
`oc_launchpad_acknowledgements` table. The write MUST be idempotent: a repeated
acknowledgement of the same `(announcementKey, userId, contentVersion)` MUST NOT
create a second row and MUST return success. A recipient MUST be able to write a
receipt **only for their own** `userId`; any attempt to write a receipt on
behalf of another user MUST be rejected with `403` (ADR-005, no IDOR).

Only the announcement's audience MAY acknowledge it. The audience is the live
members of the groups its template routes to or, without group routing, the
owners of the dashboards holding a copy. In both cases the recipients of a
share of a personal dashboard holding the announcement (every user it is
shared with and every live member of a group it is shared with) MUST be in the
audience, and so MUST the live members of the group of a group dashboard
(`group_shared`) holding it, who open that dashboard as members: they see the
widget, so they MUST confirm it like the owner, the announcement MUST be
pending for them (REQ-ACK-002), and they MUST appear in the read-receipt
report (REQ-ACK-004). The audience is no wider than who can already open the
dashboard; the dashboard for every user (the `default` group sentinel) adds no
one. A user reached through several dashboards MUST be asked once per
announcement.

#### Scenario: First acknowledgement writes exactly one receipt

- **GIVEN** user "alice" with no receipt for `announcementKey` `ak-1` at version `1`
- **WHEN** she `POST`s an acknowledgement for `ak-1`
- **THEN** the system MUST insert exactly one row `(ak-1, alice, 1, <now>)`
- **AND** MUST return success with the stored `acknowledgedAt`

#### Scenario: Repeated acknowledgement is idempotent

- **GIVEN** user "alice" already has a receipt for `(ak-1, alice, 1)`
- **WHEN** she `POST`s the same acknowledgement again
- **THEN** the system MUST NOT insert a second row
- **AND** MUST return success with the original `acknowledgedAt` unchanged

#### Scenario: A user cannot acknowledge on behalf of another user

- **GIVEN** authenticated user "alice"
- **WHEN** she `POST`s an acknowledgement whose body names `userId = "bob"`
- **THEN** the system MUST return `403`
- **AND** MUST NOT write any receipt for bob

#### Scenario: Only the announcement's audience can acknowledge it

- **GIVEN** an announcement whose template routes to group "sociaal-domein", and authenticated user "mallory" who is not a member
- **WHEN** she `POST`s an acknowledgement for that announcement, or for an announcement key that no placement carries
- **THEN** the system MUST return `403`
- **AND** MUST NOT write any receipt
- **AND** the audience MUST be resolved for the session user, never for a user named in the request

#### Scenario: A share recipient of a personal dashboard must confirm

- **GIVEN** user "tom" asks for a read confirmation on a widget of his personal dashboard and shares the dashboard view-only with "pieter", who holds no copy
- **WHEN** pieter's outstanding items are listed
- **THEN** the announcement MUST be pending for pieter and his view of tom's dashboard MUST show the blocking prompt
- **AND** pieter MUST appear as pending in tom's read-receipt report
- **AND** a user the dashboard is not shared with, and who holds no copy, MUST still be rejected with `403`

#### Scenario: A member of a group dashboard's group must confirm

@e2e exclude A group dashboard fixture with a member account is not in the e2e rig yet; pinned by tests/Unit/Service/AcknowledgementServiceTest.php (testMembersOfAGroupDashboardAreInTheAudience, testPendingListsAnAnnouncementOnAGroupDashboardOfTheUser) and measured with compdiff on LpIntranet.

- **GIVEN** group dashboard "Intranet" of group "medewerkers" holds a widget that asks for a read confirmation, and "pieter" is a member of "medewerkers"
- **WHEN** pieter's outstanding items are listed
- **THEN** the announcement MUST be pending for pieter and his Intranet MUST show the sign-off row under the widget
- **AND** pieter MUST be allowed to acknowledge it and MUST appear in the read-receipt report
- **AND** a user who is not a member of "medewerkers", and holds no copy or share, MUST still be rejected with `403`

