# Proposal: dashboard-list-stable-order

## Why

Dashboard lists come back ordered by `created_at` only, a timestamp with second precision. Dashboards created in the same second (an import, a seed, a parent with its child pages made in one go) tie, and PostgreSQL returns ties in any order, so the switcher showed a parent's children in a different order from one load to the next. The launchpad live lane saw it on PostgreSQL 16: `dashboards-tree-ui.spec.ts:152` read "HR, Vacation rules, Onboarding" in one run and "HR, Onboarding, Vacation rules" in the next.

## What changes

`DashboardMapper::findByUserId`, `findByGroup` and the group bucket of `findVisibleToUser` order by `created_at` and then by `id`. A tie now keeps the creation order on every database. Lists that do not tie come back in the same order as before.

## Scope

Mapper ordering only. No schema change and no API shape change.
