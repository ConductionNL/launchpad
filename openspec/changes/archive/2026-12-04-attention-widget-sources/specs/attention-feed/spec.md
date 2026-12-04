## ADDED Requirements

### Requirement: The attention widget can carry its own sources
The attention widget MUST, with `content.sources` set, count each listed source after the apps' declared sources, as
the signed-in user, by the rules of an `appinfo/attention.json` item, with `appId` naming the app that owns the
records and the link. It MUST name a source that breaks a rule as failed and keep the others. It MUST prefix the
source's `action.path` with `/apps/<appId>`. Without `content.sources` the widget MUST read the apps' declarations only.

#### Scenario: a case due in three days
- GIVEN an attention widget whose `content.sources` lists Dossiq cases with assignee `@me` and a deadline from tomorrow
  up to a week
- AND the reader has one case due in three days and none past their deadline
- WHEN the widget renders with `itemCards: true`
- THEN it shows that case as a row linking to `/apps/dossiq/cases/<id>`

#### Scenario: an invalid widget source
- GIVEN a widget source with severity "loud"
- WHEN the widget loads
- THEN that source's app is named as failed and the other sources still show

#### Scenario: a widget without the option
- GIVEN an attention widget without `content.sources`
- WHEN it loads
- THEN it counts the apps' declared sources only, as before
