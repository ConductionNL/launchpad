# Proposal: absent-registers-answered-in-page

## Why

A list or number that hides when its source is not on the instance
(REQ-TMPL-022) waits for the browser's question
`GET /apps/openregister/api/objects/{register}/{schema}?_limit=1`, asked at
boot (REQ-TMPL-022a). On a board made for several apps (the Frankendesk and
KvK boards, `mijn-werkdag`) the instance usually lacks some of them, and for
each missing app the page still sends one request whose answer the server
already knows when it renders the page: the app's register does not exist.
Those requests share the eight php-fpm workers with the board's real reads.

## What

When the page renders, LaunchPad looks up the register of every hideable
source of the dashboard it carries, through OpenRegister's register mapper
without rights or organisation filters. A register that does not exist
answers 404 to every reader, so the page carries `false` for those sources
(`dashboardFirstLoad.sourceAnswers`) and the browser sends no question for
them. A register that exists is not answered: whether its list answers 404
depends on the reader's rights and the schema, so that question is still
asked as before. Any other lookup failure, or no OpenRegister, answers
nothing.
