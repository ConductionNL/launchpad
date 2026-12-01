## ADDED Requirements

### Requirement: REQ-DEMO-025 The kvk workload chart names people, not accounts

The workload chart of the kvk demo seed MUST group the cases by `assignee` with `groupBy.users: true`, so each bar
reads the colleague's display name.

#### Scenario: Ruud reads the workload

- GIVEN the kvk demo seed is installed
- WHEN Ruud Hofstede opens the team lead's start page
- THEN the bars read "Yusuf Demir", "Sanne Verhoeven" and "Iris Brouwer", not "yusuf.demir" or "iris.brouwer"
