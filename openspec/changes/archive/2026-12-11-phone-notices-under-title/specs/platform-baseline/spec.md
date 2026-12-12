# platform-baseline Delta: phone-notices-under-title

## MODIFIED Requirements

### Requirement: A phone offers to put LaunchPad on the home screen (REQ-PLB-009)

On a screen narrower than 768 px, in a browser tab (not already opened as an installed app), the workspace SHALL show a
banner above the first widget: "Put LaunchPad on your home screen" with "Then your workplace opens with one tap, like
an app", and the buttons "Not now" and "Install" (nl "Zet Launchpad op uw beginscherm", "Niet nu", "Installeren").
On a phone-width screen with a title widget (REQ-TTL-002) the banner SHALL sit under the title widget, above the other
widgets (board LpMobile).
Where the browser offers an install prompt, Install SHALL open it; where it does not (Safari on iOS), Install SHALL
show the steps for the browser's Share, Add to Home Screen. "Not now" SHALL hide the banner on that device for 30 days.
The banner SHALL NOT show once the page runs as an installed app, on a wider screen, in the kiosk view or on a public
page. It SHALL be reachable by keyboard and screen reader like any notice.
