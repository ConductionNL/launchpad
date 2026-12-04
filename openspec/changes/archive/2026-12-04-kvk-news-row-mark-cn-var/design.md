# Design
Rename the hook to the `--cn-` namespace the wrapper allows, keep the old name as an inner fallback so nothing that set it
on an ancestor breaks. Seed value: `var(--kvk-basis-color-highlight-bg-default, var(--color-primary-element))`.
