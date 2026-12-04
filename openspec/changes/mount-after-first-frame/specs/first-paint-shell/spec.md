# Delta: first-paint-shell

## ADDED Requirements

### Requirement: The page mounts after its first frame

The workspace page SHALL mount its app in a task after the browser's first
animation frame, not inside its deferred script, so the server's shell paints
and the page's other scripts start before the app's boot task. A hidden page
or a browser without animation frames SHALL mount at once, and a frame that
does not come within one second SHALL NOT keep the page from mounting.

#### Scenario: A visible page

- **GIVEN** a reader opens the workspace in a visible tab
- **WHEN** `main.js` has evaluated
- **THEN** the app mounts in the first task after the next animation frame, once

#### Scenario: A tab opened in the background

- **GIVEN** a reader opens the workspace in a hidden tab
- **WHEN** `main.js` has evaluated
- **THEN** the app mounts at once
