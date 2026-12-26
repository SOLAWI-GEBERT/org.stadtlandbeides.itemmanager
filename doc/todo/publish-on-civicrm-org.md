# TODO: Publish on civicrm.org for in-app updates

Goal: CiviCRM shows new Itemmanager releases under Administer → System Settings → Extensions and installs
them with one click. CiviCRM only does this for extensions that are listed in the civicrm.org Extension
Directory **and** have passed the formal review ("Recommended Extension", the docs use this as a synonym for
"automated distribution").

Reviewed on 2026-12-26 against the CiviCRM Developer Guide:

* <https://docs.civicrm.org/dev/en/latest/extensions/publish/>
* <https://docs.civicrm.org/dev/en/latest/extensions/lifecycle/>
* <https://docs.civicrm.org/dev/en/latest/extensions/info-xml/>

The review criteria were taken from a summary of the lifecycle page. Re-read the page before opening the
review request.

## Summary

The formal prerequisites (public GitHub repo, valid `info.xml` in the root, AGPL licence, semantic version
tags) are met or need small fixes. Three review criteria are open and decide whether this route works at all:

1. The extension changes the schema of a core table (`civicrm_line_item`).
2. The directory expects more than 25 reported users.
3. The extension is only tested on Joomla and Standalone.

Clarify these three with the directory administrators before investing in the rest
(<https://chat.civicrm.org/civicrm/channels/extensions>).

## Blocking review criteria

- [ ] **Core table schema.** Criterion: "Must not modify SQL schema of standard civicrm-core tables".
      `sql/upgrade_4500.sql` (run on install and by `upgrade_4500()`) changes `unit_price`, `line_total` and
      `tax_amount` of `civicrm_line_item` from `DECIMAL(20,2)` to `DECIMAL(20,4)`. The README documents it, but
      it contradicts the criterion. Options: ask for an exception, or store the four-decimal values in an own
      table.
- [ ] **Adoption.** Criterion: more than 25 reported users according to the CiviCRM statistics. Ask whether a
      listing without "Recommended" status is the realistic first step. Without that status there are no
      in-app updates.
- [ ] **All CMS variants.** Criterion: works in Standalone and on every CMS, no known incompatibilities. Tests
      run on Standalone (buildkit) and Joomla. Drupal, WordPress and Backdrop are untested.
- [ ] **Dependencies at a similar stage.** `info.xml` requires `uk.co.compucorp.membershipextras` and
      `org.project60.sepa`. Check on civicrm.org that both have a stable release and are listed. CiviCRM enables
      dependencies but does not download them.

## Repository and release fixes

- [ ] **Tag the current version.** `info.xml` says 4.5.0, the newest tag is `4.4.0`, and `dev` is 42 commits
      ahead of it. The tag must equal `<version>` exactly. The existing scheme without a `v` prefix is right
      (the docs show `1.2.0` and say nothing about a prefix).
- [ ] **Update `<releaseDate>` with every release.** It still says 2026-03-08, the date of 4.4.0. Version and
      release date are the two fields the directory needs for a new release.
- [ ] **Decide the release branch.** `main` stands at 4.4.0, GitHub's default branch is `dev`. The README says
      `main` holds the releases. Merge `dev` into `main` before tagging, or change the sentence.
- [ ] **Remove files that do not belong in a release.** 18 tracked files: `.DS_Store`, `.idea/` (including
      `.idea/dataSources`, check it for connection details), `__pycache__` under `.agents/`, and
      `.claude/settings.local.json`.
- [ ] **Replace `.gitignore`.** It is a 709-line Joomla template that does not fit an extension repo.
- [ ] **Consider a `.gitattributes` with `export-ignore`** for `tests/`, `.agents/`, `.claude/`, `.github/`,
      `build/`. The docs do not say what the distributed zip contains, so ask before relying on it.
- [ ] **Same description everywhere.** The criterion wants the same text in `info.xml`, the README and the
      directory entry, and it must name changes to existing data. The `info.xml` description is one short
      line; the README is much more detailed. Write one paragraph that mentions the `civicrm_line_item` change
      and the optional AI assistant, and use it in all three places.
- [ ] **Check `<compatibility>`.** `<ver>5.45</ver>` is read as "5.45 and newer, including 6.x", so no extra
      6.x entry is needed. Whether the code really still runs on 5.45 is not tested; raise the value to the
      oldest version that is actually tested.

## Already fine

- Public GitHub repository, `info.xml` in the root, `type="module"`.
- Licence AGPL-3.0 in `info.xml` and `LICENSE.txt`.
- `develStage` is `stable`; alpha and beta tags are not listed in the directory.
- Issue tracker on GitHub is given under `<urls>`.
- No overrides of core PHP or template files: everything lives under `CRM/Itemmanager` and
  `templates/CRM/Itemmanager`.
- Source strings are English and go through `ts()` (426 calls); German comes from `l10n/`.
- The AI assistant is off until an API key is saved, and the README describes which data is sent. The
  criterion allows data sharing when the description says so.
- A test suite and a lint workflow exist (optional criterion).

## Process once the blockers are cleared

1. Register on civicrm.org and create the entry: Create content → Add an extension
   (<http://civicrm.org/node/add/extension>). If the menu entry is missing, ask for access in the extensions
   channel.
2. Set the "Git URL" field to the GitHub repository. By default civicrm.org creates a project on
   lab.civicrm.org; GitHub is allowed.
3. Push the release tag. For GitHub the directory needs up to 24 hours to detect it.
4. Open an issue with the "extension-review" template in the review request project:
   <https://lab.civicrm.org/extensions/extension-review-requests/-/work_items>. Any community member who did
   not work on the extension can review; the directory administrators decide.
5. After approval, every further release is: raise `<version>`, update `<releaseDate>`, tag, push.

In-app installation is only offered while the extension has a stable release from the last two years that is
compatible with the site's CiviCRM version.

## Alternative if the review is not achievable

Install releases by URL, which needs no directory entry but shows no update notice in the UI:

```bash
cv dl org.stadtlandbeides.itemmanager@https://github.com/SOLAWI-GEBERT/org.stadtlandbeides.itemmanager/archive/refs/tags/4.5.0.zip
```
