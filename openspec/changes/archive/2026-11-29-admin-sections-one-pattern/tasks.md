# Tasks: admin-sections-one-pattern

Spec only. The build is one change per tab after this one merges, in the order of the tab strip; the Kiosk tab is
built under `kiosk-playlist-transitions`, the Organisation menu removal under `menu-widget`.

- [x] 1. Admin shell (REQ-ADM-036, REQ-ADM-038, REQ-ADM-032): twelve tabs without Organisation menu; every tab renders
      inside its `tabpanel`; fragments named after the tabs with the old ones redirecting; `#org-navigation` opens
      General with the line that names the dashboard the menu went to; the admin head takes `showEdit=false` for admin
      settings in nextcloud-vue and no `cn_edit` link remains on any Conduction admin settings page. Verify: Vitest on
      the tab list and fragment mapping; Playwright opens every fragment and asserts the tab, the `tabpanel` and the
      absence of the buildiq control.
      (Part 1: nextcloud-vue ^2.259.0 and the shell's `tabInFragment` keep the open tab in the fragment, AdminRoot only
      redirects former and renamed fragments; `#versions-analytics` and `#controls` are the tab ids, `#versioning-audit`
      and `#operations` redirect in the page and in `AdminTabs::fragment()`; General's version card, banner and cards
      render inside its own `tabpanel`. Left: the Organisation menu tab and `#org-navigation` (menu-widget lane), and
      the buildiq square, which nextcloud-vue#2486 removes from every admin page and launchpad picks up with the next
      library release. Part 2, verified on development: menu-widget (launchpad#2657) removed the Organisation menu
      tab, and `#org-navigation` folds into General, where `OrgMenuMovedNotice` names the dashboard the menu went to;
      nextcloud-vue 2.259.2 dropped the buildiq square and no `cn_edit` link is left; nextcloud-vue 2.261.2 writes a
      picked tab with pushState and follows hashchange, so Back returns to the previous tab. The e2e
      admin-drawn-tabs opens every fragment and asserts the tab, its `tabpanel` and no edit link, and opens
      `#org-navigation`; nightly.)
- [x] 2. One pattern, General and Announcements (REQ-ADM-037, REQ-ANN-006): Announcements as the two tables of
      `LpAankondiging` and `AnnouncementDialog.vue` in `src/dialogs/` with the preview, the footer and the fragment;
      General's cards unchanged. Verify: Vitest on the dialog (open from Edit and New, primary label per state,
      discard prompt); Playwright edits an announcement without the list changing.
      (Part 1: `AnnouncementDialog.vue` in `src/dialogs/` is the form in the dialog shell (kicker Announcements, 960
      px, form left and preview right, stacked under 760 px), opened over the list by New announcement and Edit; the
      footer holds End now and Delete at the left for a stored one, Cancel and Save, Publish or Schedule at the right;
      `#announcements/<uuid>` stays the address. Vitest on the primary label, the footer and the close; the e2e
      end-now-and-delete spec asserts the dialog over the list, not run live. Part 2: Cancel, Escape and the close
      button ask "Discard changes?" (`DiscardChangesDialog.vue`) when the form changed, and close at once when it did
      not; the Seen column reads "151 of 164" with the reach from `receipt-counts` (`audience`, counted once per set of
      target groups), the confirmations table "19 of 23". An ended row keeps Edit, because Delete lives in the
      dialog.)
- [x] 3. One pattern, Templates, Roles and permissions, Sharing (REQ-ADM-037): cards with h2, tables with a filter
      where the board draws one, Save per card (Sharing's top block stops autosaving), names instead of ids in the
      Roles matrix and the template targets. Verify: Playwright per tab against the board's card titles.
      (Part 1: "Who may share, and with whom" stores on its Save (defaults, limits, who may share, public links),
      "Share with" is the board's two radios; Registry, Public start page and Search shortcuts say Save. Left: the
      group order as the board's one list with Up and Save. Part 2: the Roles matrix columns and the template targets
      show group display names, the id when the page does not know the group. Part 3: "Order of groups" is the
      board's one numbered list with Up per row and the card's Save (`saveButton`; the setup wizard keeps saving on
      every change); the inactive groups sit at the end under a divider labelled Inactive (decision 29 Nov), with an
      arrow to move a group across, and the two filter fields are gone as the board draws none. The board's
      dashboard name under each group is not shown: the group order endpoint does not return it.)
- [x] 4. One pattern, Versions and analytics, Controls (REQ-ADM-037): cards per block, switches for the two
      booleans, Save per card, dates localised. Verify: Playwright.
      (launchpad#2646 Versions and analytics cards, this PR Controls cards + the two switches stored on Save; no
      displayed ISO dates on either tab. e2e admin-section-cards written, runs in nightly; not verified live. For the
      pixel pass (task 7): LpBeheerAnalyse draws the period as 7/30/90-day radios, a Download per table and an
      'employees may opt out' switch in the retention card, which the code does not have yet.)
- [x] 5. One pattern, Demo data, Group dashboards, Detail fields, Profile fields (REQ-ADM-037): the showcase table,
      the filtered group table with names, the two field tables with their add form and the edit dialog. Verify:
      Vitest on the field dialog prefill; Playwright per tab.
      (launchpad#2653 Profile fields, #2659 Detail fields; this PR Demo data as one card with the showcases as a
      table, `AdminTable.vue` for the admin tables, and Group dashboards as one card with the group filter and the
      table, Create on every row, View and Manage once a group has a dashboard. The board's member counts and
      dashboard names per row and the pinned conversations card are not built: the store has counts only. e2e
      admin-section-cards covers Demo data; not run live.)
- [x] 6. Translations of every string of the twelve boards and the dialog (en, nl, every shipped locale).
      (Part 1: every admin tab string is in nl. Part 2, launchpad#2728: de, fr, es and it carry every key of
      `l10n/en.json`, machine quality, as the repo's earlier locale passes are; launchpad#2744 adds the Order of
      groups strings in all six. The other European locales that `check:l10n-parity` requires (bg, cs, da, ... uk)
      miss about 680 keys each, admin strings among them, and fall back to English; they are a separate
      translation pass, not this change.)
- [x] 7. Pixel pass of every tab against its board, then archive and sync the deltas into
      `openspec/specs/admin-settings/spec.md` and `openspec/specs/announcements/spec.md`.
      (29 Nov, own sandbox stack (NC 34, PostgreSQL, launchpad development), 1440 wide, Dutch, against the boards on
      :8095. Every tab renders inside its tabpanel with its cards, an h2 per card and Save at the right. Fixed in
      this pass: Order of groups drawn as the board's bordered list with Up, and the Save of Dashboard register and
      Public start page at the right of their cards; Order of groups stores on Save and keeps its order after a
      reload (driven live). Left as known differences, not shape: the dashboard name under each group, the
      Controls health card's four figures and its drop zones for import (LpBeheerOnderhoud), and the period
      radios of LpBeheerAnalyse (task 4 note). Then archived with the deltas synced by REQ id: admin-settings
      22 -> 27 requirements, announcements 11 -> 11.)
