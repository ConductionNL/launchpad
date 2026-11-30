# Delta: initial-state-contract

## ADDED Requirements

### Requirement: A reader page carries what image widgets may load from (REQ-INIT-013)

A page that only reads a dashboard (a public share link, the public start page, a kiosk screen and an embed) SHALL
provide its initial state through the builder as page `reader`, with exactly the key `imageSites` (`{mode: string,
hosts: string[]}`, default null on the JS side) beside `_schemaVersion`. The key already exists on the Workspace page,
so the schema version does not change.

#### Scenario: A share link carries imageSites

- WHEN a visitor opens a public share link
- THEN the page carries `imageSites` with the allowed websites' mode and Embed hosts
