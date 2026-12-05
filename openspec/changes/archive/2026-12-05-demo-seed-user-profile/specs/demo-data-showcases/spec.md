## ADDED Requirements

### Requirement: A seed user can carry profile fields
A seed user MAY carry `profile` with `role`, `organisation` and `headline`, each a text or a map of texts by
language. `demo:load` MUST write each given field to the user's Nextcloud profile, in the run's language when the map
has it, else in English, else the map's first text, and MUST keep the field's visibility. A user without `profile`
MUST keep their profile unchanged.

#### Scenario: A new colleague shows role and team
- GIVEN the zuiddrecht seed gives Yasmina `profile.role` "Permits adviser" and `profile.organisation` "Permits team"
- WHEN `occ launchpad:demo:load` runs without `--lang`
- THEN Yasmina's profile role is "Permits adviser" and her organisation "Permits team"
- AND the New colleagues card lists her with that role and team

#### Scenario: A Dutch run takes the Dutch text
- GIVEN a profile role `{"en": "Permits adviser", "nl": "Adviseur vergunningen"}`
- WHEN `occ launchpad:demo:load --lang=nl` runs
- THEN the profile role is "Adviseur vergunningen"

#### Scenario: A re-run writes nothing new
- GIVEN the profile already holds the seeded values
- WHEN the seed loads again
- THEN the account is not updated
