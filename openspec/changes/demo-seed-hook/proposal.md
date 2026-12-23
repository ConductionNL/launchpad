# Proposal: demo-seed-hook

## Why

A demo environment gets its content through one route: the setup wizards' example-set install, which OpenRegister also runs from a line in `config.php` (OpenRegister change `example-sets-from-config`). LaunchPad's boards, colleagues and catalogue live in LaunchPad's own tables, so they cannot be OpenRegister objects in the set. Today they arrive only through `occ launchpad:demo:load --seed=zuiddrecht-boards`, run by hand from workspace-demo's `demos/zuiddrecht/tenant/setup.sh`.

## What changes

- `DemoSeedHook` is the one route that loads a demo seed. `occ launchpad:demo:load` calls it, and so does OpenRegister when an example set's LaunchPad fragment names it as its seed hook.
- The hook's `apply(seed, options, accounts)` loads the seed (every language it ships, or `options.lang`), retires the showcases when asked, gives the run password to the users the seed creates, writes the LaunchPad preferences the options list, and marks the setup wizard and the setup's demo-data step done. It returns the UUIDs of the boards it created.
- `revert(seed, record)` deletes those boards with their children and placements.
- LaunchPad ships `lib/Settings/example-sets/zuiddrecht.json`, naming the hook with seed `zuiddrecht-boards` and hanneke's closed maintenance notice.

## Impact

- No new route and no new data: the seed files are unchanged.
- The hook does not implement OpenRegister's interface. OpenRegister calls it by its two methods, so LaunchPad keeps working without OpenRegister.
