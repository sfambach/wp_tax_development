# Test 1 – development module on a test copy (slot 4)

Only on a test copy of the site, never live. Nothing is printed, no mail is sent. Restore the database snapshot afterwards.

## Code under test (build the plugin zips from git)
| Plugin | Commit |
|---|---|
| wp-taxonomy-modeler | fd17f15 (head of PR #997, `git fetch origin pull/997/head`; contains main 74498da) |
| wp_tax_stock | b818dc4 (PR #819, contains main e453049) |
| wp_tax_manufacturing | 742cc8e (PR #368, contains main 658ed2d) |
| wp_tax_development | this branch |

## Run (in the WordPress root of the test copy)
1. Install the four plugins (modeller → stock → manufacturing → development) and activate wp_tax_development.
2. `wp eval-file wp-content/plugins/wp_tax_development/tests/testcopy/test-1/setup.php` – dry run of act B1 only.
3. `wp eval-file wp-content/plugins/wp_tax_development/tests/testcopy/test-1/setup.php apply` – act B1, roles from its refs, data job «Gliederung».
4. `wp eval-file wp-content/plugins/wp_tax_development/tests/testcopy/test-1/szenarien.php` – scenarios; writes szenarien.md / .json.
5. Without the module (scenario 8): deactivate wp_tax_development, then run `wp_tax_stock/scripts/dev/test-steps-filter-check.php`; it must pass. (`released-revisions-check.php` needs the seeded fixture site of CI and does not run on a copy of the live data; CI covers it.)
6. Restore the database snapshot.

Results to hand back: szenarien.md, szenarien.json, setup-result.json, roles-after-b1.json, datenjob-gliederung.json and PHP log lines mentioning wp_tax_development.

Output lines are German on purpose: the results go straight into the review list.

## Scenarios
S11 release transition · S1 new board · S7 revision 2 folded · S5 checksums / hand edit · S6 preview to trash · S2 topic test steps for the stock · S4 find · S3 compilation → board (known gap) · S7b successor project · S9 import B7 dry run on five old posts · S12 pages and project link · S10 way back (undo_act of every test act). Status per scenario: ok · Befund (product) · Testfehler (script).

## Test 2 (after D-1838 went live)
A copy taken after 26.12.2026 already holds act B1 and the data job. `setup.php` then only offers the live roles from
`roles-live.json` and stops. New scenarios: S3 (board conversion and its way back), S13 (test steps from a device's data),
S14 (Fazit facts from Fertigung), S9b (B7 written once, with sources). Needs Fertigung with `taxmod_mf_revision_facts`.
