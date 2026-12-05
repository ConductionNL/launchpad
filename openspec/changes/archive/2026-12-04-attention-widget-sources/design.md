# Design

- The check runs in the browser (`widgetSource` in `src/services/attentionFeed.js`) with the rules of
  `AttentionDeclarationValidator`: the widget content is page data, so no server endpoint changes. The counts still run
  as the signed-in user against OpenRegister, so its access rules decide what is counted, as for app sources.
- `action.path` is prefixed with `/apps/<appId>` as the validator does, so a widget source cannot link outside an app.
- The kvk source starts at tomorrow (`deadline[gte]: @today+1d`) so it never lists a case Dossiq's own
  "past deadline" item (`deadline[lt]: @today+1d`) already lists.
