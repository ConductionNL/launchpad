# Delta: prometheus-metrics

## MODIFIED Requirements

### Requirement: The admin page shows the app's health (REQ-PROM-011)

The Controls tab of the LaunchPad admin page MUST show a Health card as board `LpBeheerOnderhoud` draws it: under the
title the time of the check ("Checked today at 10:40."), then four figures in words (REQ-ASET-026): Database ("in
order" or "cannot be reached"), Background jobs ("last run 10:40" or "not run yet"), News feeds ("1 of 6 does not
answer", "all 6 answer" or "none in use") and Widget file storage (a size), and a Check again button that checks once
more. The card MUST say "Checking…" while it waits and "The health check did not answer." when the check fails. A
figure that is not in order MUST say so in words, not only in colour. The public health check endpoint (REQ-PROM-007)
is unchanged.

#### Scenario: A healthy app

- **GIVEN** Noor is a Nextcloud administrator and the database answers
- **WHEN** she opens the Controls tab of the LaunchPad admin page
- **THEN** the Health card says "Checked today at" with the time, and Database reads "in order"

#### Scenario: A degraded app

- **GIVEN** the database cannot be reached and one of six news feeds failed its last fetch
- **WHEN** Noor opens the Controls tab
- **THEN** Database reads "cannot be reached" and News feeds reads "1 of 6 does not answer"
