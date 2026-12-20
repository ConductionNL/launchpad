## ADDED Requirements

### Requirement: REQ-TMPL-030 A shipped template installs its texts in every language it ships
A shipped template SHALL install every translatable text of its widgets as a language map of its own language and every
language shipped beside it as `<id>.<language>.json`; a text without a translation SHALL stay as written, and links,
filters and identifiers SHALL never be translated.

#### Scenario: An English reader of the Dutch conduction template
- GIVEN the `conduction` template (language nl) with `conduction.en.json` beside it
- WHEN an admin installs it and a reader whose Nextcloud language is English opens it
- THEN the hero's sentence reads "You have {tasks} and {tickets}." with the counts filled in, and its primary action "To my cases"
- AND a Dutch reader sees "Je hebt {tasks} en {tickets}."

#### Scenario: A template that ships no translation
- GIVEN `mijn-werkdag`, with no `mijn-werkdag.<language>.json`
- WHEN it is installed
- THEN its widgets are installed exactly as written

@e2e exclude Needs an installed template and two reader languages; pinned by ShippedTemplateServiceTest.
