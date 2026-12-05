# A start page for a team lead

## Why

A team lead's start page (board LpTeamLead) shows how the team stands: open
cases, the work per colleague, the lead time per case type against a norm, the
deadlines at risk with the next step per case, who is in today, the agenda and
the news. Launchpad has most widgets, but a chart cannot be fed from an app
endpoint nor drawn against a norm, a table row cannot carry its next action,
and the people widget does not show presence. nextcloud-vue adds those three
as generic options (#2587 bar-list norm, #2588 next action cell, #2589 people
presence); launchpad has to let the chart options through and ship the page.

## What changes

- `ChartHost` forwards `endpointSource`, `valueFormat`, `barMax` and `barNorm`
  to `CnChartWidget`, so a placement can draw a bar list from an app endpoint
  against a norm.
- A shipped template `teamleider` ("Mijn team", category Werkplek): header,
  four Dossiq figures, open cases per handler (`chart` bar list grouped by `assignee`), lead time per
  case type (`chart` bar list with a norm of 5 working days), deadlines at
  risk (`object-list` with a `nextAction` column), team today (`people` with
  status and the present count), agenda and news. Configuration only: the
  team's group, the action labels and the norm are placement content an
  administrator changes in the editor.

Nothing names an organisation: an organisation-specific variant (its own
action labels, news feed and team group) is a copy of the template.
