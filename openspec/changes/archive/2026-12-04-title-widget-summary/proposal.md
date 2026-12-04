# The title widget can say a sentence with live counts

## Why
Board kvk/Dashboard (the KCC start page) puts one sentence under the greeting: "Vandaag staan er 7 zaken op jouw naam,
1 vraag van het KCC en 2 termijnen lopen deze week af." The greeting there is launchpad's title widget
(`heading: 'greeting'`), which has no such line. nextcloud-vue's CnHeaderWidget got `content.summary` (#2627), but a
ground header is converted into the title widget, so the page never renders that header.

## What changes
- Title widget content `summary: { text, counts: [{ name, register, schema, filter?, one?, other? }] }` (generic,
  opt-in): under the heading a sentence whose `{name}` placeholders become live OpenRegister counts, each in its `one`
  form for 1 and its `other` form otherwise (`{n}` the number). A map keyed by name (CnHeaderWidget's shape) is read too.
- The sentence shows only once every count is read; a count that does not answer leaves it out. No guessed numbers.
- Counts are read with the tile count service (viewer's own session, cached a minute). Its filter values now also
  resolve `@today` and `@today±Nd` to a local date, besides `@me`.
- `summary.text` and `summary.counts[].one|other` are translatable widget texts of the title type.
- kvk seed: the `kcc` page's title says the sentence (cases, KCC questions, deadlines this week of the reader).
