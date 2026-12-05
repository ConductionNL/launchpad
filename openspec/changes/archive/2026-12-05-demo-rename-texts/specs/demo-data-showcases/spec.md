## ADDED Requirements

### Requirement: The stored demo texts can name another organisation
`occ launchpad:demo:rename <from> <to>` MUST replace every case-sensitive occurrence of `<from>` with `<to>` in the
stored dashboard names and descriptions, dashboard translations, widget titles, tile titles, widget text
translations and contents, and announcement titles, texts and text translations. It MUST NOT change identifiers,
links, users or groups. It MUST refuse an empty name, a name over 64 characters, two equal names, and a name with
quotes, backslashes or angle brackets, and then change nothing.

#### Scenario: A demo in another organisation's house style
@e2e exclude Unit: phpunit tests/Unit/Service/DemoSeedRenameTest.php (replaces the name in every text column and nowhere else)
- GIVEN a loaded demo whose intranet menu reads "Work at Zuiddrecht"
- WHEN an administrator runs `occ launchpad:demo:rename Zuiddrecht Baarn`
- THEN the menu reads "Work at Baarn" and the command reports the rows it changed per column

#### Scenario: A name that would break a stored text
@e2e exclude Unit: phpunit tests/Unit/Service/DemoSeedRenameTest.php (refuses a name that would break a stored text)
- GIVEN a loaded demo
- WHEN the command is given `Ba"arn` as the new name
- THEN it fails with a message and no text changes
