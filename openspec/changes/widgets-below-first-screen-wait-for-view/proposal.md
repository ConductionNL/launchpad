# Proposal: widgets-below-first-screen-wait-for-view

## Why

The Workspace speed budget (ADR-124) is red on main. The full CI dispatch 50532477850 (launchpad 13e19b32, 19 Dec 2026) measured the Workspace as usable after a 1429 ms median, which is 727 ms over the 702 ms floor; a page may add at most 600 ms. Its first useful content came at 1137 ms against a 946 ms target. A page counts as usable once no fetch is in flight. On the CI stack every read costs 250 to 350 ms, and php -S serves them one at a time. The reads still on the load path come from widgets that are not on the first screen: the people list (row 15), calendar events and activity. They load during the measurement because REQ-WDG-047 mounts every widget within two screen heights in the first render, and the observer in REQ-WDG-044 reaches one viewport ahead.

## What

- Only a widget whose top row starts on the first screen mounts in the first render (REQ-WDG-047). The renderer chunks of the widgets within two screen heights still start loading as soon as the dashboard is known, so a widget just below is quick once it is scrolled to.
- A widget further down mounts its content, and so asks its source, when its card comes into view. Until then it mounts once the page has settled (2.5 s after the card appeared, at the next idle moment), or before printing (REQ-WDG-044). The card itself (frame, title, placeholder) still shows from the start.
- This reverses the reach that `2026-12-16-widgets-within-reach-mount-at-once` gave the first render. That change saved an observer round for widgets that loaded during the page load anyway. After this change they do not load during the page load at all.

## Out of scope

- The allowance itself (Ruben's decision).
- The Admin settings budget (bundle size, a library job).
