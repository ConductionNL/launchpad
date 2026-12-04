# Proposal: hideable-widgets-read-with-the-question

## Why

A list or number that hides when its source is not on the instance
(REQ-TMPL-022) was not created until OpenRegister had answered the source
question, so its own reads (schema, rows) left one whole request later. On the
KvK Vandaag board "Mijn werkvoorraad" started its reads at ~592-626 ms, right
after the question (sent at ~426 ms) came back; hideable-sources-asked-at-boot
had already moved the question to boot, but the wait stayed.

## What

The widget is created at once and reads beside the question; the card keeps
its placeholder until both its first content and the answer are in, so a
widget whose source is not here still never shows before it is hidden. Only
on an instance without the source does the widget send reads that come back
404; those are never shown.
