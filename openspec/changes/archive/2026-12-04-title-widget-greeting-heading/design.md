# Design
- `src/utils/titleWidget.js`: `HEADING_MODES`, `titleContent` passes `heading: 'greeting'` through, `greetingHeading()`.
- `TitleWidget.vue`: `greetingAsHeading`, `heading`, `dateLine`; class `lp-title-widget--greeting-heading`.
- No new UI strings: the option is configuration (seed or manifest); a form control would add a string to every locale
  and can follow in its own change.
- First paint (FirstPaintShell) still prints the name until the widget mounts; left as is.
