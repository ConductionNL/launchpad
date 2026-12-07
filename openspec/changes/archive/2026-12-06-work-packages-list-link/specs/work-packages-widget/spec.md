# Delta for work-packages-widget

## ADDED Requirements

### Requirement: A placement links the card to the list in OpenProject (REQ-WP-008)
The work packages API MUST answer `listUrl`, the OpenProject page of the list it read, when the integration's instance
address is an http(s) address. A `work-packages` placement MAY set `content.listLink`, a label. When it does and the
list was read with a `listUrl`, the widget MUST report that label and address as the card's link. Without `listLink`,
without a `listUrl`, or after a failed read it MUST report no link.

#### Scenario: The card ends in a link to OpenProject
- GIVEN a placement with `listLink` "Everything in OpenProject" and an integration at https://op.example
- WHEN the person's work packages are listed
- THEN the card ends in the link "Everything in OpenProject" to https://op.example/work_packages

#### Scenario: No link without the option
- GIVEN a placement without `listLink`
- WHEN the work packages are listed
- THEN the card shows no link, as before
