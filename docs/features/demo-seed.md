# Demo seed: the boards as a running demo

The demo seed fills a LaunchPad instance with the people, dashboards and data of the LaunchPad boards on
[identity.conduction.nl/screens](https://identity.conduction.nl/screens/). The seed itself is data, in
`data/demo-seed/zuiddrecht-boards.json`. Its source is `screens-src/launchpad/DEMO-SEED.md` in the design-system
repository.

```bash
occ launchpad:demo:load
occ launchpad:demo:load --seed=frankendesk-boards     # the English seed of the La Frankendesk demo
occ launchpad:demo:load --retire-showcases            # also uninstall the bundled showcases
occ launchpad:demo:load --password='another-password' # password for users this run creates
occ launchpad:demo:load --lang=en                     # English only
```

Seeds that ship with LaunchPad include:

| Seed | Organisation | Language | Default password |
|---|---|---|---|
| `zuiddrecht-boards` (default) | Gemeente Zuiddrecht, a fictitious Dutch municipality | English, with Dutch texts | `Zuiddrecht-demo-2026!` |
| `frankendesk-boards` | Joint Office for Shared Workplaces, a fictitious European public body | English, with Dutch texts | `Frankendesk-demo-2026!` |
| `voorbeeldzaken-boards` | Ministerie van Voorbeeldzaken, a fictitious Dutch ministry | Dutch, with English texts | `Voorbeeldzaken-demo-2026!` |
| `officeeu-boards` | Two customers of Office EU, a fictitious Nextcloud host | Dutch, with English texts | none, it uses existing accounts |

A seed sets the password of the users it creates with its `defaultPassword`. A seed without one uses
`Zuiddrecht-demo-2026!`. `--password` overrides both. The two seeds share no users, groups, dashboards or
announcements, so you can load one after the other on the same instance.

A load marks the Launchpad setup wizard complete, so it does not open over Admin settings > Launchpad on a demo.

The rest of this page describes the Zuiddrecht seed. The La Frankendesk seed is described under
[The La Frankendesk seed](#the-frankendesk-seed).

The seed is written in English (its `language` field), and `data/demo-seed/zuiddrecht-boards.nl.json` holds its Dutch
texts. English is the primary language of every dashboard it writes. Without `--lang` the seed loads in every language
it ships: each dashboard gets its name in English and Dutch,
and each widget title and text holds both, so every user sees the dashboards in their own Nextcloud language and sees
them switch when they change it. Announcement titles and texts hold both languages the same way, with English as
the announcement's primary language. Texts that hold one value, the app catalogue and the announcement categories,
load in the language of the seed's first user (`pieter`), then in the server's default language. With `--lang` the seed loads in
that one language only; a language without a translation file loads the English seed. Person names, addresses, the
municipality name, filters on app data and folder names stay as written.

Every translation file maps each text a reader sees to its translation, and a text that stays the same maps to itself.
`tests/Unit/Service/DemoSeedIntegrityTest.php` fails on a key the seed no longer has and on a text with no entry.

You can run it as often as you like. Every dashboard has a fixed UUID, so a second run updates the same rows and
leaves the same state. Users that already exist keep their password. The first-run user `nieuw` loses its own
dashboards on every run, so the first visit can be shown again.

The bundled showcases (Gemeente Duin, Intranet Zuiddrecht and the others) are visible to everyone. While one is
installed, no user sees the first-visit page "U heeft nog geen dashboard". Use `--retire-showcases` on a demo instance
that must show it.

## Demo accounts

These accounts are for demo instances only. Never load the seed on an instance with real users.

Password of every account the seed creates: `Zuiddrecht-demo-2026!`

| User | Name | Groups | What you see |
|---|---|---|---|
| `pieter` | Pieter Jansen | vergunningen, medewerkers, bedrijfsvoering | Vandaag (opens first), Mijn werkplek, Intranet, Team Vergunningen, Managementinformatie (view only) |
| `marieke` | Marieke Jansen | vergunningen, teamleiders, medewerkers | owns Team Vergunningen, shared with vergunningen |
| `sanne` | Sanne de Vries | vergunningen, medewerkers | Team Vergunningen as a member who may add widgets |
| `thomas` | Thomas Brouwer | vergunningen, bestuurszaken, medewerkers | |
| `yasmina` | Yasmina El Amrani | vergunningen, medewerkers | |
| `hanneke` | Hanneke Visser | directie, bedrijfsvoering, medewerkers | Managementinformatie |
| `communicatie` | Team Communicatie | communicatie, medewerkers | Intranet Zuiddrecht |
| `beheer` | Functioneel beheerder | admin, launchpad-beheer | the admin pages |
| `nieuw` | Noor Nieuw | none | the first visit |

Managementinformatie is a view-only dashboard of the group bedrijfsvoering, so Pieter sees it as a member of that
group. `nieuw` is in no group on purpose. Intranet Zuiddrecht is a dashboard of the group medewerkers, and a member of that
group never sees the first-visit page.

## What the seed writes

- Groups and users above, with their memberships of the seeded groups.
- The app catalogue: one entry per app tile (Zaaksysteem, Outlook web, TOPdesk, Raadsinformatie, Kadasterviewer,
  Declaraties, Talk, Agenda, Word, Bestanden, Smoelenboek, Verlof en rooster, Personeelsgids).
- The allowed sites for embedded pages, news feeds and live tiles.
- Two announcements: the new way of handling Woo requests, and the maintenance banner of the case system.
  Every seeded announcement shows for 90 days from the load (an entry's `showForDays` changes that), so a manager can
  open and save it without choosing a "Show until" first.
- The folder Vergunningen in Marieke's files with four example files, shared with the group vergunningen. The files are
  small real documents (Word, Excel and PDF with one line of fictitious text) from `data/demo-seed/files/`, so an
  office editor opens them. A file an earlier run left empty is filled on the next run.
- Five dashboards: Vandaag, Mijn werkplek, Intranet Zuiddrecht, Team Vergunningen and Managementinformatie.

A tile of an enabled app becomes an app tile once that widget type ships; until then it is a launcher tile in the
tile's colour. A widget whose type does not exist yet is placed as its fallback (Mijn zaken as a case list) or
skipped, and the command lists it. Run the seed again after a release with new widgets to place them.

Lists and counters that read dossiq, pipelinq or decidiq stay empty until those apps and their demo data are
installed: run their own demo seeds, for example `occ dossiq:demo:seed`, then open the dashboards again.

## The La Frankendesk seed {#the-frankendesk-seed}

`frankendesk-boards` fills the public La Frankendesk demo: one Nextcloud workplace in the design language of La Suite
numérique, with OpenProject, XWiki, Element and La Suite Docs next to it. The organisation is the Joint Office for
Shared Workplaces, a public body several European governments share. It does not exist. Every person in it is made up,
and every mail address is on `joint-office.example`.

The seed is written in English. `data/demo-seed/frankendesk-boards.nl.json` holds its Dutch texts, so it loads in
English and Dutch, and `--lang=nl` loads it in Dutch only. Person names, product names and the organisation name stay as written.

```bash
occ launchpad:demo:load --seed=frankendesk-boards --retire-showcases
```

### Demo accounts

Password of every account the seed creates: `Frankendesk-demo-2026!`

| User | Name | Groups | What you see |
|---|---|---|---|
| `ines` | Inês Carvalho | staff, digital-policy, management-info | Today (opens first), My workplace, Intranet, Digital policy unit, Management view (view only) |
| `lukas` | Lukas Novák | staff, digital-policy, team-leads | owns Digital policy unit, shared with digital-policy |
| `aoife` | Aoife Byrne | staff, digital-policy | Digital policy unit as a member who may add widgets |
| `matteo` | Matteo Ferrante | staff, digital-policy | a new colleague who starts in five days |
| `zofia` | Zofia Kowalczyk | staff, management-info, team-leads | Management view |
| `sanna` | Sanna Virtanen | staff, communications | Intranet; writes the announcements |
| `operator` | Workplace administrator | admin, workplace-admins | the admin pages |
| `newcomer` | Elif Aydın | none | the first visit |

### What the seed writes

- Six groups: All staff (`staff`), Digital policy unit, Team leads, Management information, Communications and
  Workplace administrators.
- The app catalogue, one entry per tile: Mail, Calendar, Files, Office, Talk, People directory, Task boards,
  OpenProject, XWiki, Element, Docs, Staff handbook, Cases (Dossiq) and Customers (Pipelinq).
- Five announcements, among them the new travel policy and a maintenance notice for the wiki.
- The folder Digital policy in Lukas's files with four example files, shared with the group digital-policy.
- Five dashboards: Today, My workplace, Intranet (a group dashboard of staff), Digital policy unit and Management view
  (a view-only group dashboard of management-info, with figures entered by hand).
- At the bottom of Today, the section Cases and customers with a tile for Dossiq and one for Pipelinq. Without those
  apps the two tiles are left out.

The tiles for the rest of the stack link to paths on the demo host: `/openproject/`, `/xwiki/`, `/element/` and
`/docs/`. The seed names no host, because each La Frankendesk install has its own. Their catalogue entries get the full
address on your instance, taken from `overwrite.cli.url`. Route those paths to the services in your reverse proxy, or
change the address of each entry in the app catalogue. A tile of a Nextcloud app that is not
enabled, such as Mail or Talk, is left out until the app is enabled and the seed runs again.

## The Ministerie van Voorbeeldzaken seed {#the-voorbeeldzaken-seed}

`voorbeeldzaken-boards` fills the ministry setup of workspace-demo: the Ministerie van Voorbeeldzaken, a
fictitious Dutch ministry that handles Woo requests, Kamervragen, subsidy decisions and policy notes. It is written
in Dutch; `data/demo-seed/voorbeeldzaken-boards.en.json` holds its English texts.

```bash
occ launchpad:demo:load --seed=voorbeeldzaken-boards --retire-showcases --password="$password"
```

Its accounts and groups are those of OpenRegister's example set `voorbeeldzaken` (same ids, names, e-mail addresses
and memberships), so the seed and the set can load in either order. Two accounts exist only in this seed: the
workplace administrator `werkplekbeheer` and newcomer `jesse.kramer`, on his first visit.

| User | Who | Lands on |
|---|---|---|
| `femke.dewit` | Femke de Wit, Woo-coördinator | Vandaag |
| `wouter.dijkstra` | Wouter Dijkstra, senior beleidsmedewerker, directie Beleid | Vandaag as board rijkshuisstijl/LpToday draws it: quick links, Vandaag eerst, his notes in the approval route, his agenda, ministry news, ways of working, directie Beleid |
| `hans.koster` | Hans Koster, afdelingshoofd Informatie en Parlement | Mijn team |
| `daan.mulder` | Daan Mulder, jurist, Juridische Zaken | Vandaag with Mijn taken first: his open tasks, the approval steps a Decidiq route assigns to him among them (OpenRegister puts each step in his calendar as a task), then Vandaag eerst, his agenda, his cases, documents and Juridische Zaken |
| `yasmin.bouzid`, `lieke.brouwer` | Case handlers for Woo, Kamervragen and subsidies | |
| `annemiek.vos` | Annemiek Vos, directeur Beleid, sees Managementinformatie | |
| `sophie.vanleeuwen` | Sophie van Leeuwen, Communicatie, edits the intranet | |

The boards are the generic Launchpad boards; the house style comes from thematiq. Tiles for Euro-Office, OpenProject,
XWiki, Element and Docs link to the same relative paths as in `frankendesk-boards`.

## The Office EU seed {#the-officeeu-seed}

`officeeu-boards` fills the start pages of the officeeu setup of workspace-demo. Office EU hosts Nextcloud for small
businesses and single users, and the demo is the environment its customers work in. It is written in Dutch;
`data/demo-seed/officeeu-boards.en.json` holds its English texts. All people and companies are made up.

The seed uses the accounts and groups that workspace-demo's officeeu seed makes (`"accounts": "existing"`), so it never
creates or changes an account. Run it after that seed:

```bash
occ launchpad:demo:load --seed=officeeu-boards
```

It writes two group dashboards after board `officeeu/LpWorkspace`, and every member starts on their own:

- **Thuis**, of the group `peeters`: Anouk Peeters, a self-employed photographer, and her partner Joris.
- **Vandaag bij Lindt**, of the group `lindt`: the five people of Architectenbureau Lindt.

Each has a greeting, tiles for a new document, spreadsheet or presentation (they open Files, where New makes a file
that opens in Euro-Office), links to all files, shared with me and favourites, recent work (needs the Activity app)
and the calendar of the next two weeks. The board's storage meter is left out: there is no storage widget yet.

