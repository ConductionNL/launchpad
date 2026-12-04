# Proposal: livetile-failure-remembered

## Why

A live tile remembered only successful readings. When its upstream failed, every page load of every reader fetched
again and waited for the same failure before the tile could answer stale or empty. On the Zuiddrecht demo, Hanneke's
"KCC waiting time" tile points at a host of the fictional municipality that never resolves: `GET /api/livetile/{id}`
took 733-926 ms on every load (the API rule is 100 ms) and set her start page's total (~1.3 s). With a real upstream
that is down or slow the same happens, up to the 15 s request timeout, on every load.

## What

A failed fetch is remembered for at most 60 seconds, and never longer than the tile's own refresh interval. Meanwhile
the endpoint answers at once with what a failure answers today: the last-known value marked stale, the empty stale
shape, or the guard's refusal with its reason. After the backoff the next load fetches again.
