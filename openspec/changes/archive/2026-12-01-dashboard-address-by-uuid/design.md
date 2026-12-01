# Design

`dashboardIdForAddress(dashboards, ref)` in the dashboard store:
1. a row whose `uuid` equals `ref` gives its `id`;
2. an all-digit `ref` is returned as is (today's behaviour);
3. anything else gives `null`, and `openDashboard` does nothing.

Applied in `openDashboard` (after the first load) and to the kept request when the first
load finishes. Opening the already active dashboard is a no-op. No backend change: the
by-id API keeps its `int` parameter.
