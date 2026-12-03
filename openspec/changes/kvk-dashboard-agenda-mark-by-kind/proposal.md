# kvk Dashboard agenda bars by kind of appointment

## Why
The kvk/Dashboard board colours the Agenda bars by kind: the counter appointment ("balie 2") magenta #aa418c, the call
back ("telefonisch") orange #f56600, the rest petrol. Live every bar is petrol.

## What changes
Configuration only, using nextcloud-vue CnCalendarWidget `content.markVariantWhen` (nextcloud-vue#2719): the kvk seed's
`kcc` Agenda placement maps location "balie" to variant `counter` and "telefonisch" to `phone`, and sets
`--cn-calendar-mark-counter` (kvk action-1, #aa418c) and `--cn-calendar-mark-phone` (kvk warning, #f56600). Takes effect
once launchpad's lock reaches the nextcloud-vue release with #2719; until then the keys are ignored.
