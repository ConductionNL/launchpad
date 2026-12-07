# Proposal: kvk-team-lead-quiet-refusal

## Why
Coordinator note (1 Dec 13:45): "Doorlooptijd per zaaktype" on the kvk team lead page showed Dossiq's English permission
warning. openregister #11547 gives the team lead the reporting role; a reader who still lacks it should see a quiet Dutch
line, not a warning card.

## What changes
Seed data only: the teamleider Doorlooptijd chart's `endpointSource` sets `refusedLabel` (generic, nextcloud-vue #2641).
Until launchpad's nextcloud-vue lock carries #2641 the key is ignored. Other demos and pages untouched.
