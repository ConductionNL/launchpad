---
status: done
---

# Team Lead Start Specification

## Purpose

A team lead's start page (board LpTeamLead) shows how the team stands: open cases, the work per colleague, the lead time per case type against a norm, the deadlines at risk with the next step per case, who is in today, the agenda and the news. Launchpad lets a chart placement read an app endpoint against a norm and ships the page as the template `teamleider`.

## Requirements

### Requirement: a chart placement can draw a bar list from an endpoint against a norm (REQ-TLS-001)

A chart placement's `endpointSource`, `valueFormat`, `barMax` and `barNorm` MUST reach `CnChartWidget` unchanged, from the content or from `content.props`.

#### Scenario: lead time per case type
- GIVEN a placement with `chartKind: "bar-list"`, an `endpointSource` and `barNorm: { value: 5 }`
- THEN the chart widget receives the endpoint source and the norm

@e2e exclude covered by src/components/Widgets/Renderers/__tests__/ChartPresets.spec.js 'draws a bar list from an endpoint against a norm (REQ-TLS-001)' (vitest)

### Requirement: launchpad ships a start page for a team lead (REQ-TLS-004)

Launchpad MUST ship a template `teamleider` named "Mijn team" that an administrator can install like any shipped template. It MUST hold a header, team figures, the work per colleague, the lead time per case type against a norm, the deadlines at risk with a next action per row, the team's presence, the agenda and the news, all as placement configuration.

#### Scenario: an administrator lists the shipped templates
- WHEN the administrator opens the shipped templates
- THEN "Mijn team" is listed beside "Mijn werkdag", with 11 widgets reading the dossiq register

@e2e exclude covered by ShippedTemplateServiceTest::testTheListingNamesWidgetsNothingRegisters (phpunit)
