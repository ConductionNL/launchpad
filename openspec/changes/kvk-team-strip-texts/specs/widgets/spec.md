## ADDED Requirements

### Requirement: A placement's header link can carry lead text
WidgetWrapper MUST hand `content.headerLink.lead`, in the reader's language, to the card as the header link's `lead`
when it is non-empty, and MUST leave the link object unchanged otherwise.

#### Scenario: Team strip
- GIVEN a placement with headerLink `{ label: "weekstart om 09:30 in kamer 3.08", href, placement: "header", lead: "Ruud Hofstede is teamleider · " }`
- WHEN it renders
- THEN the card header shows "Ruud Hofstede is teamleider ·" as text before the link
