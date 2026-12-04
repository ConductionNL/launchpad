# Design
## Decisions
- Reuse CnHeaderWidget for the figures (content `{plain, figures}` only), so the reading, formats, links and colours of
  figures stay one implementation.
- No form control yet: figures are configuration, kept on edit.
- The board's summary sentence ("Je hebt vandaag ...") waits for a nextcloud-vue release with CnHeaderWidget
  `summary` (#2627); not part of this change.
