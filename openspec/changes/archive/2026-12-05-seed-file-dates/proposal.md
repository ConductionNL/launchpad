# Seed files carry a change date, and Team files reads as board LpDepartment

## Why

Board LpDepartment draws "Team files" with the folder in the header note
("Files · folder Permits"), no folder line, 4 files newest first with "10:12",
a weekday, "28 Sep" and "25 Sep", and a card sized to its content (238px).
Live (workspace-demo run 47532607224) drew all four files at the seed's own
minute ("03:09 PM"), an extra "Folder Vergunningen" line, and a 460px card.

## What changes

- The demo seed's `files` entry may carry `modified`: per file name a time
  relative to now as strtotime reads it ("today 10:12", "-3 days 11:40");
  each seed run sets that file's change time. Without it nothing changes.
- zuiddrecht seed, LpDepartment Team files: `folderLine: false` (nextcloud-vue
  #2879), `headerNote` "Files · folder Permits" (nl "Bestanden · map
  Vergunningen"), `sizeToContent: true`, and the four files dated today 10:12,
  -3, -7 and -10 days.
