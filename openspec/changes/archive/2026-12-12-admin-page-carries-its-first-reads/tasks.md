# Tasks: admin-page-carries-its-first-reads

- [x] 1. `AdminApiReads` answers the five first reads in-process; `CarriedApiRead` is the shared read helper.
- [x] 2. `AdminFormState` provides them as `adminApiReads`; `settings.js` installs the carried reads with that source.
- [x] 3. Unit: `AdminApiReadsTest`, `AdminFormStateTest`, `carriedApiReads.spec.js`, `loadInitialState.spec.js`.
- [x] 4. e2e: `admin-first-reads.spec.ts` asserts the page sends none of the five reads; `performance.spec.ts`
   measures the budget.
