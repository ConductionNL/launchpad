# Read confirmations on group dashboards, asked in the card's foot row

## Why
Board LpIntranet draws "New way of working for Woo requests" with its read confirmation inline: the announcement's
text, then a foot row with "I have read this", a cross that also counts as read, and the deadline. Live, the
zuiddrecht-boards seed puts that confirmation on a text widget of the group dashboard `demo-intranet` (group
medewerkers), but the confirmation was pending for nobody: `AcknowledgementService::getPending` read only the user's
own and personally shared dashboards, and the audience only template groups, recipients and personal shares. And when
pending, the prompt was a blocking overlay over the widget instead of the board's row.

Coordinator decision 2026-12-08T12:03:19Z (delegated by Ruben) on the cloud-lptq-lp-done question of 11:46:02Z: extend
the read confirmation to group dashboards, audience = the groups the dashboard is shared with, no wider than who can
already open it, and redraw the prompt inline to the board, the cross counting as read so REQ-ACK-002 holds.

## What changes
- REQ-ACK-003: the live members of the group of a `group_shared` dashboard holding the announcement are in its
  audience; the `default` sentinel (every user) adds no one.
- REQ-ACK-002: the prompt is the card's foot row under its content: the sign-off with the author's sentence ("I have
  read this" by default), a cross that records the same receipt, the deadline as "Confirm before 9 October". Still no
  dismiss, close or snooze that skips the receipt.
- Demo seed: the Woo announcement's sentence is "I have read this" (nl "Ik heb dit gelezen"), as the board.

## Not in this change
The board's "128 of 164 colleagues confirmed" count, "Open announcement" and "Manage" links need a reader-side count
and an announcement behind the text widget; they stay as compdiff flags for the coordinator.
