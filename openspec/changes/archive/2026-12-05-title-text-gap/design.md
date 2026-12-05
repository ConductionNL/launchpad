# Design
A custom property on the root, like `inlineInset` and `blockOffset`: the stylesheet's own gap stays the fallback, so
an absent key renders exactly as before. Booleans and strings that are not numbers are ignored. The first paint shell
draws only greeting headings, which have no seed with a text gap, so it does not need the key.
Offset arithmetic for the seed: the 12px extra gap lifts the centred title 6px; blockOffset -16 lifts it 16px more,
22px in all (117.5 to 95.5).
