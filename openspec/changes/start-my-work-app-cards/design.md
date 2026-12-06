# Design

- No new widget: `stat` (CnStatWidget) is registered by nextcloud-vue and renders on any launchpad dashboard through
  the full widget catalogue (`getWidgetTypeEntry`); the templates mijn-werkdag and teamleider already place it.
- Only dossiq has a source in the zuiddrecht demo (decidiq and Tasks are not installed, pipelinq's question schema
  is not seeded as a count source), so the other three cards carry `staticValue` with the board's figures, like the
  voorbeeldzaken figures. They are fictional demo figures.
- The label is the app name alone so the card pairs with the board card (compdiff matches on the title text); the
  board's second line under the name ("Zaken") has no field in CnStatWidget's default look and is left out.
- Card metrics (padding, number size) are measured first and then set in the Start dashboard's customCss if needed.
