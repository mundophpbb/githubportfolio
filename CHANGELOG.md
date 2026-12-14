# Changelog

## 1.7.4 - 2026-12-14

- Follow the Ducatibox style in its dark and light themes on the public page and on the
  Forum Portal block. The colour tokens read the style's own variables (--dbx-*,
  --maincolor), so the switch between the themes applies without a page reload. Other
  styles keep the prosilver colours.
- Links, success and error colours are mixed with the text colour of the style, so they
  stay readable on a dark and on a light surface.
- Highlight the version written in composer.json: it is now a filled label with a tag icon
  beside the card title instead of a small label among the others. A different Download
  Center version stays among the small labels.
- No change to saved data or settings.

## 1.7.3 - 2026-12-14

- Reorganize the ACP Catalog tab. Each project now takes two compact lines: repository,
  category, visibility, featured, order and discussion on the first; "Customize presentation"
  and the card preview on the second, using the full width with the fields in two columns.
- Category has its own column instead of sitting under the repository name.
- Group the search, the link diagnostics and the publication filters in one filter box.
- Collect the six field explanations in a single "Help with the fields" section, closed by default.
- Show the result count and the Previous/Next links above the table as well, and the
  current page next to the links below it.
- Let the table scroll inside its own box on narrow screens instead of widening the page.
- No change to saved data, field names or behavior.

## 1.7.2 - 2026-12-13

- Show each project's version on the public cards and the Forum Portal block, read from the
  "version" of composer.json on the repository's default branch.
- Read composer.json only for projects pushed since their last check, from
  raw.githubusercontent.com: no API quota is used and the token is not sent.
- Keep the Download Center version as a second "Download" badge only when it differs from
  the GitHub version, so an outdated download is visible at a glance.
- Add tests for version reading, reuse and retry.

## 1.7.1 - 2026-12-05

- Convert every file to UNIX (LF) line endings, as required by the phpBB Extension Pre Validator (EPV).
- Follow the SE Appearance palette (optional) on prosilver Special Edition and its child
  styles: surfaces, panels, tints, text, links and accents through the --gp-* variables;
  filled buttons, the active filter and accent badges use the category colours.
- Split the ACP page into tabs: Status, Catalog, Settings, Portal block and Featured.
  All tabs stay in one form, so saving still sends every field; without JavaScript
  every section is shown as before.
- Reopen the Catalog tab after a search, filter or page change, otherwise restore the
  last tab for the browser session; links into a tab (such as "edit Download Center
  link") open it.
- Mark tabs that hold unsaved changes, and open the tab of a field that fails browser
  validation on submit.
- Support arrow keys, Home and End between tabs (WAI-ARIA tabs pattern).
- Add tests/tabs-regression.cjs.

## 1.7.0 - 2026-11-24

- Build the Forum Portal block only on the portal page; other pages get the navigation link only.
- Load the stylesheet and image script only where cards are shown.
- Refuse activation on PHP older than 8.1 or phpBB outside 3.3.15–3.3.x, with an explanation.
- Answer 404 on the public page while the extension is disabled.
- Build local discussion links from phpBB's board URL with session handling, matching the ACP diagnostics.
- Ignore accents and case in public and ACP search.
- Order by displayed title with natural numbers in both the default and the visitor "name" sort.
- Add a setting for the number of featured cards in the portal block (default 2, as before).
- Share one card template and one row builder between the public page and the portal block.
- Use empty alt text for card images and keep a single discussion link per card.
- Derive the ACP stylesheet cache key from the file instead of a hard-coded version.
- Clarify the minimum permissions for the optional GitHub token.
- Add template rendering checks through phpBB's Twig environment.
- Split the GitHub service: github_client (HTTP, pagination, rate limits), catalog_builder
  (publication rules, ordering, portal and preview) and github_api (synchronization facade).
  Service names and the public API are unchanged.
- Move the ACP page into the injected mundophpbb.githubportfolio.controller.acp service;
  the ACP module only delegates to it.
- Add a check of every services.yml argument against the constructor it feeds.
- Send conditional GitHub requests with per-page ETags and rebuild 304 pages from the
  saved catalog; with a token, an unchanged catalog no longer uses API quota.
- Bind stored ETags to a hash of the token and add the page_validators column
  (migration v_1_7_0_validators).
- Add SQLite checks of the catalog table, its migrations and catalog_store.
- Add a GitHub Actions workflow: lint and all suites on PHP 8.1 to 8.4, plus EPV.
- Warn in the ACP when scheduled synchronization appears to have stopped, with advice
  for web-triggered and system cron.
- Restyle the public page, the Forum Portal block and the ACP to match the MundoPHPBB
  Changelog extension: prosilver palette, panel headers with stats, flat buttons, pill
  badges and filters, card-style ACP fieldsets and a brand-coloured repository table.
- Colour each card by repository language (GitHub's language colours) through the card's
  left border, a light tint and the language dot; also on the language filters, the ACP
  rows and the ACP card preview.
- Replace the 1,352-line public stylesheet with a 487-line rewrite.

## 1.6.0 - 2026-11-24

- Filter by discussion problems, download problems or both across the ACP catalog.
- Combine link diagnostics with text search and publication filters.
- Keep the diagnostic filter across pages and after saving.

## 1.5.0 - 2026-11-24

- Add read-only diagnostics for saved local discussion and Download Center links.
- Show missing topics and posts, restricted discussions, moved topics and fallback to topics.
- Distinguish missing, disabled or pending items, unavailable categories and items without active versions.
- Add a shortcut to edit an affected Download Center link.

## 1.4.0 - 2026-11-24

- Add bulk visibility, featured and category editing for selected ACP projects.
- Review the affected projects before applying changes to the visual editor.
- Keep existing project ordering when a different field is edited.

## 1.3.0 - 2026-11-24

- Search the full synchronized catalog in the ACP before pagination.
- Match repository names, custom titles, categories, descriptions and languages.
- Combine search with publication filters and preserve it after saving.

## 1.2.0 - 2026-11-24

- Add publication status filters and counts for the full ACP repository list.
- Keep the active filter when paging, saving settings or refreshing the catalog.
- Allow global settings to be saved from a filter with no matching projects.

## 1.1.0 - 2026-11-24

- Add a saved-settings publication preview in the visual ACP repository manager.
- Show the default catalog page or the reason a project is excluded.
- Show which projects fit in the Forum Portal block and why others stay out.
- Share catalog and portal display logic with the preview.

## 1.0.0 - 2026-11-24

- Request compressed GitHub responses when PHP cURL is available.
- Increase the connection and per-request timeouts within the existing
  20-second synchronization budget.
- Prevent the public pagination controls from causing horizontal scrolling.
- Verify live public GitHub synchronization, scheduled refresh and preserved
  RC1 project settings on phpBB 3.3.19.

## 1.0.0-RC2 - 2026-11-24

- Move automatic GitHub synchronization to phpBB cron.
- Store the last complete catalog per account in the database so it survives
  phpBB cache purges and failed requests.
- Serialize manual and scheduled updates and respect GitHub retry deadlines.
- Search, filter, sort and paginate the full public catalog.
- Resolve Download Center item details only for the displayed public cards.
- Verify the Download Center 1.3.10 access and version-selection behavior.
- Remove the obsolete ACP template and normalize source line endings.

## 1.0.0-RC1 - 2026-11-16

- Add a shared-stylesheet ACP card preview using unsaved project row values.
- Keep preview actions inert, show hidden/filter states and label unverified downloads.
- Track unsaved form edits and register native navigation protection only while dirty.
- Confirm refresh operations that would discard edits; keep normal saving uninterrupted.
- Restore navigation protection after another handler cancels a submission or on page return.
- Consolidate obsolete public CSS and remove shadowed declarations without changing
  existing computed declarations in the comparison fixtures.
- Contain long names/actions, align card footers and adapt grids to narrow containers.
- Respect reduced-motion preferences and keep hidden ACP feedback explicitly hidden.
- Use phpBB's UTF-8 escaping helper at the render boundary and the config service API.
- Use SHA-256 for transient editor row identifiers; stored repository identities are unchanged.
- Complete missing translated ACP labels and include the GPL v2 license text.
- Prepare installation, upgrade and validation documentation for the 1.0 release candidate.

## 0.5.0-dev - 2026-11-16

- Add optional account-scoped project-to-Download-Center item mappings in the ACP.
- Offer enabled, approved items from enabled categories through shared suggestions.
- Show an item-page Download action and current-version badge on public/portal cards.
- Keep file access, rate limits, minimum-post requirements and counting in Download Center.
- Match Download Center 1.3.5 view access and current-version/fallback selection rules.
- Resolve item metadata using read-only, visitor-specific batched queries.
- Hide optional metadata for denied viewers or absent/disabled/incompatible integration.
- Preserve unavailable saved mappings and reject invalid new links before any writes.
- Add integration checks with the real phpBB SQLite driver and source access-gate parity.
- Reuse existing TEXT presentation storage without adding a new migration.

## 0.4.0-dev - 2026-11-16

- Add optional image and demonstration URLs per project in the visual ACP editor.
- Preserve existing custom presentation while extending its JSON metadata.
- Require HTTPS image URLs and HTTP/HTTPS demo URLs without credentials.
- Reject incomplete or invalid media inputs before saving any settings.
- Add an ACP image preview loaded only when its presentation section is opened.
- Debounce preview URL edits and provide translated feedback on image failures.
- Display compact, proportionate images on public and portal project cards.
- Lazy-load public images without a referrer header and hide failed image frames.
- Add a demo action that opens in a new tab with noopener/noreferrer protections.
- Keep empty image/demo fields optional and allow explicit removal by clearing.
- Let the refresh action bypass browser URL validation while preserving its
  saved-settings-only behavior.
- Extend PHP and JavaScript regression coverage without adding a new migration.

## 0.3.0-dev - 2026-11-16

- Add optional project categories, local titles and local descriptions in the ACP.
- Reuse categories through an input suggestion list without editing GitHub.
- Display custom presentation and category badges on public and portal cards.
- Keep original repository identities, links and cached API data unchanged.
- Scope custom presentation by GitHub account and preserve off-page assignments.
- Restore GitHub presentation when custom fields are cleared.
- Combine category, language and text filters with live result and section counts.
- Let visitors sort by displayed name, last update, stars or portfolio order.
- Keep featured and regular sections separate during visitor sorting.
- Reject incomplete, stale and oversized presentation edits before any writes.
- Add migration v_0_3_0 for the new TEXT setting and extend regression coverage.

## 0.2.0-dev - 2026-11-16

- Add a paginated ACP repository manager with visibility, featured status, order,
  discussion links and search within the current page.
- Preserve absent and off-page repository settings when saving visual edits.
- Reject stale, expired and incomplete editor submissions before writing settings.
- Separate saving settings from refreshing the catalog.
- Preserve blank token fields, support explicit removal and never render saved tokens.
- Move long lists and the token to phpBB TEXT configuration through a migration.
- Fetch additional GitHub API pages within bounded request limits.
- Keep the last successful catalog after transport, HTTP, JSON or pagination failures.
- Add synchronization diagnostics and automatic retry backoff.
- Keep featured ordering when a selected-repository list is configured.
- Add public search combined with language filters and accessible pressed states.
- Distinguish C, C++ and C# language filters.
- Escape external card values and reject unsafe discussion targets.
- Move ACP CSS and JavaScript, and public filtering JavaScript, into dedicated files.
- Remove the obsolete duplicate ACP template and complete missing language keys.
