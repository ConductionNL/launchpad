# Proposal: embed-subjects-read-once

## Why

Every launchpad page render describes the active board's publication state, which asks whether the board has
readers (REQ-PUB-002). For a personal board with no share, link, kiosk link, child or group audience that question
ends in `DashboardAudience::isEmbedded`, which read every embed token through OpenRegister to see whether one names the
board. Building OpenRegister's object service for that read cost 17 of the 18.4 ms CPU it took, out of a 99.6 ms
render (excimer, 30 renders, PHP 8.3), and it was paid on every page load of every reader with such a board.

## What

The ids and uuids of the boards the embed tokens name are kept in the distributed cache for five minutes. Every token
write through LaunchPad's embed store (create, update, revoke, delete) drops the kept list, so the answer changes with
the next render; a token written past LaunchPad (straight into OpenRegister) counts once the entry expires. Without a
distributed cache, or when the token store cannot be read, the behaviour is as before.
