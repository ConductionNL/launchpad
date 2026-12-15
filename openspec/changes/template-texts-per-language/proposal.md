# A shipped template installs its texts in every language it ships

## Why
On cloud.conduction.nl the today-first hero of the `conduction` template mixed languages for a reader whose Nextcloud
speaks English: the widget's own texts ("Good afternoon", the date, "Nothing needs you first today.") followed the reader,
the template's texts ("Je hebt 54 open taken ...", "Naar mijn zaken") stayed Dutch (launchpad cloud feedback, item 4).
The demo seed already writes every translatable text as a language map from `conduction-boards.en.json`; the template
install path wrote the Dutch strings only.

## What changes
- A shipped template may carry translations beside it: `data/templates/<id>.<language>.json`, a `language` and a
  `strings` map of each source text to its translation (the demo seed's format).
- `ShippedTemplateService` turns every translatable text of the template's widgets (the paths of
  `lib/widget-text-paths.json` and the column titles) into a language map at install, the template's own language first,
  through the seed's `DemoSeedLanguages`. Readers then get their own language with the template language as fallback
  (REQ-WTL-003).
- `conduction.en.json` ships the English texts of the `conduction` template (the same values as the seed's).
  `templateVersion` 10 -> 11, so an installed copy offers the update.
- The Dutch empty sentence of the hero is "Niets dat vandaag eerst moet."

## Not in this change
- English for the other Dutch templates (`commonground-werkplek`, `mijn-werkdag`, `teamleider`): each needs its own
  `<id>.en.json`.
