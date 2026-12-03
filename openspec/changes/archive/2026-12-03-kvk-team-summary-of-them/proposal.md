# The kvk team lead's header counts the late among this week's deadlines

## Why
Board kvk/LpTeamLead: "Het team heeft 42 open zaken. Zes termijnen lopen deze week af, twee daarvan zijn al over
tijd." Its figure beside it reads "6 termijnen deze week, 2 al over tijd": this week's deadlines include the ones
already past. The kvk seed's sentence counted only today onwards for "deadlines" and said "{n} zaak is al over tijd"
for the late ones, so live (report 20261203-1134) read "5 termijnen lopen deze week af, 1 zaak is al over tijd".

## What changes
Configuration of the kvk demo seed only (`data/demo-seed/kvk-boards.json`, its English strings):
- the summary count `deadlines` drops `deadline[gte] @today`, so it counts open cases due up to today + 7, as the
  figure "termijnen deze week" does;
- the count `late` says "{n} daarvan is" / "{n} daarvan zijn" (en: "{n} of them is" / "{n} of them are").

With dossiq#7973 (two cases late) the sentence reads "6 termijnen lopen deze week af, 2 daarvan zijn al over tijd".
The board spells the numbers ("Zes", "twee"); the header widget prints digits, a known difference.
Other demo seeds do not change.
