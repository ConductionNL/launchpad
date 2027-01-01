# Tasks

- [x] List every definition and its owning app
- [x] Write the templates in the owning apps (dossiq `lib/Settings/register.d/40-launchpad-report-templates.json`, launchpad `lib/Settings/register.d/report-definitions-to-templates.json`)
- [x] Parity tests (openregister `LaunchpadTemplateParityTest`, dossiq `LaunchpadReportTemplatesTest`)
- [x] Point the gallery at the templates
- [ ] Point the dashboard report widgets at the templates through `endpointSource`, and let the report page render the opened template through the engine
- [x] Remove the controller, services, settings file and routes (`ObjectRows` stays: the status report reads it)
- [x] Update tests
