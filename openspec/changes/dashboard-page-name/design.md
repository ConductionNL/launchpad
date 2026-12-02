# Design: the page name

- An attribute, not an event or API: it is state, so a theme script that loads after LaunchPad still reads
  it, and a MutationObserver follows a route change.
- Only the addressed dashboard is named, and only once the store holds that dashboard, so a start page or a
  dashboard still loading names nothing (the theme keeps its own name).
- No option: publishing changes nothing visible; the opt-in lives in the theme that shows it.
