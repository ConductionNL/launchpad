# Design

The grid already supports a card that keeps its content's height (`content.sizeToContent`, mapped in Views.vue
`gridLayout`) and packs the cards under it upward (`packsCardsUp`). Setting the flag on every Start card makes each row
as high as its content, as the board draws it. No new option.
