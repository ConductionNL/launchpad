## MODIFIED Requirements

### Requirement: Authors publish targeted announcements (REQ-ANN-001)

Administrators and the people to whom Nextcloud's admin delegation gives Launchpad's announcements setting
(admin-settings REQ-ADM-034) MUST be able to write an announcement, on the Announcements tab of Launchpad's admin page
(REQ-ANN-006), with a title, text, optional category, target groups, an optional publish time and a required end time
("Show until", nl "Tonen tot"). The server MUST check that setting before every create, change, publish, end or delete.
The server MUST show a published announcement only to people in its target groups (everyone when none are set) between
its publish time and its end time, and MUST show drafts only to managers. The server MUST refuse a new announcement
without an end time, or with an end time before its publish time, with HTTP 400; an announcement stored before this rule
without an end time MUST keep showing until a manager sets one. The form MUST explain that the announcement disappears
from every dashboard after its end time, MUST name the end time in its preview ("zichtbaar tot 30 oktober 17:00"), and
its confirm button MUST read "Schedule" ("Inplannen") when the publish time lies in the future and "Publish" otherwise.
A new announcement's "Show until" MUST start 30 days after the moment the form opens. Whenever the confirm button is
disabled, the form MUST show why next to it ("Title is required", or the end-time problem) and reference that text from
the button with `aria-describedby`. "Confirm before" MUST be labelled optional.

#### Scenario: News for one group

- **GIVEN** Karin holds the announcements setting
- **WHEN** she publishes "Inloopspreekuur privacy" in category "Privacy" for group "Medewerkers", shown until Friday 17:00
- **THEN** Pieter, a member of "Medewerkers", sees it in his Announcements widget
- **AND** Sanne, who is not a member, does not see it and gets 404 when she requests it by id

#### Scenario: Reader cannot author

- **GIVEN** Pieter is not an administrator and does not hold the announcements setting
- **WHEN** he sends `POST /api/announcements`
- **THEN** the response is 403

@e2e exclude covered by AnnouncementControllerTest::testAReaderCannotAuthor (phpunit)

#### Scenario: An end time is required

- **GIVEN** Karin writes an announcement without a "Show until"
- **WHEN** she sends `POST /api/announcements`
- **THEN** the response is 400 and names the missing end time

#### Scenario: The announcement disappears after its end time

- **GIVEN** an announcement shown until 30 October 17:00
- **WHEN** Pieter opens his dashboard on 30 October at 17:01
- **THEN** the announcement is not shown

#### Scenario: Scheduling for later

- **GIVEN** Karin sets the publish time to next Monday 08:00 on the Announcements tab
- **THEN** the confirm button reads "Schedule"

#### Scenario: Title and text are enough to publish

- **GIVEN** Karin opens "New announcement" on 1 December 09:00
- **THEN** "Show until" reads 31 December 09:00
- **AND** next to the disabled Publish stands "Title is required"
- **WHEN** she types a title and a text
- **THEN** Publish is enabled

@e2e exclude Unit: vitest src/components/Components/Announcements/__tests__/announcements.spec.js

#### Scenario: A cleared end time is named next to Publish

- **GIVEN** Karin clears "Show until"
- **THEN** Publish is disabled and "Choose until when the announcement shows" stands next to it

@e2e exclude Unit: vitest src/components/Components/Announcements/__tests__/announcements.spec.js

### Requirement: Authors preview before publishing (REQ-ANN-004)

The editor MUST offer a preview that renders the announcement with the same component readers see, as a card for news and as a banner for a notice, together with the number of people the targeting reaches. Publishing MUST be a separate action after the preview.
"Preview as" MUST offer the people the targeting reaches (everyone on the instance without target groups), searched by
name or user id through `GET /api/announcements/people`, which only announcement authors may call; the sharing limits
of the dashboard share picker MUST NOT narrow it.

#### Scenario: Preview a notice

- **GIVEN** Karin writes a notice "Onderhoud zaaksysteem zaterdag 08:00 tot 12:00" for group "Burgerzaken"
- **WHEN** she chooses "Preview"
- **THEN** she sees the warning banner as readers will and "Reaches 42 people"
- **AND** nobody else sees it until she chooses "Publish"

#### Scenario: Preview as finds a person on an instance that restricts sharing

- **GIVEN** sharing is limited to group members and Karin's announcement has no target groups
- **WHEN** she types "san" under "Preview as"
- **THEN** Sanne de Vries is offered, and "Check" says whether she sees the announcement

@e2e exclude Needs announcement authors and several users on the instance; pinned by announcements.spec.js, AnnouncementServiceTest and AnnouncementControllerTest.
