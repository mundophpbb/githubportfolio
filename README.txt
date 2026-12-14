GitHub Portfolio 1.7.4

Release
The persistent catalog is installed by migration v_1_0_0_rc2. Migration v_1_7_0
adds the featured portal slot setting and v_1_7_0_validators the ETag column.

Requirements
- phpBB 3.3.15 or later within the supported 3.3 series.
- PHP 8.1 or later, with the extensions required by phpBB.
- Outbound HTTPS access to api.github.com through cURL or PHP streams, and to
  raw.githubusercontent.com for the project versions (composer.json).
The extension manager refuses activation, with a message, on older PHP or phpBB.

Installation
1. Copy the githubportfolio directory to ext/mundophpbb/githubportfolio/.
2. Enable GitHub Portfolio in the ACP extension manager.
3. Save the GitHub username, then use Synchronize now.

Updating from 1.0.0 through 1.6.0
Replace the directory, purge the cache and re-enable as below. Migration
v_1_7_0 keeps the previous two featured cards in the portal block; migration
v_1_7_0_validators adds an empty ETag column, filled by the next sync.

Updating from the 1.0.0 release candidates or earlier versions
1. Back up the extension directory and the forum database.
2. Disable the extension without deleting its data.
3. Replace ext/mundophpbb/githubportfolio/ with the new directory.
4. Purge the phpBB cache, then re-enable the extension to apply the pending
   migrations through v_1_0_0_rc2.
5. If the account has no saved catalog yet, use Synchronize now in the ACP.

The migration preserves existing repository lists and the saved token. Long
lists and the token move to phpBB TEXT configuration storage. The legacy token
in cached configuration is cleared. Do not uninstall or manually delete database
entries as part of this update.

ACP preview and unsaved changes
- Preview card opens a dialog using the current project row, including unsaved
  text, category, featured status, optional image, demo and discussion controls.
- Empty text fields use the original GitHub values. Preview actions are inert.
  New/unavailable download mappings are labelled; no release number is invented.
- The preview uses the same public stylesheet. The active forum style can still
  affect the final presentation. Native dialog support is required for the preview.
- Close preview or press Escape to return focus to its trigger.
- Edits are tracked in memory, including checkboxes and settings. Restoring all
  original values clears the dirty state. Search text is not treated as an edit.
- Leaving with unsaved changes uses the browser's native navigation warning.
  Synchronize now asks before discarding edits and uses the saved settings.
- Saving does not prompt to discard changes. A cancelled submission restores the
  navigation guard. No drafts, tokens or other form content are persisted by JS.
- Remote images are loaded only when their presentation section or card preview
  is explicitly opened. Invalid image URLs are never assigned as preview sources.

Publication preview
- The visual repository manager shows which synchronized projects appear in
  the public catalog and the Forum Portal block, using saved settings.
- For each visible project it shows the default catalog page. For excluded
  projects it shows the first rule that blocks them. Portal status includes
  block settings, availability and the limit for featured or regular cards.
- Publication filters cover the full synchronized list, with result counts.
  Navigation keeps the selected filter. The editor saves the projects on the
  current page and preserves settings for the other projects.
- Search the full synchronized list by repository name, custom title, category,
  description or language. Search combines with publication filters and
  persists when paging or returning after saving.


Bulk editing
- Select projects in the current ACP results page and choose a visibility,
  featured or category action.
- Review the affected repository names, then apply the changes to the editor.
  Use Submit to save them through the visual editor.
- Visibility and featured status are separate settings. Public filters can
  still exclude a project marked as visible.

Link diagnostics
- The ACP checks saved discussion and Download Center links on the current
  results page. Select a link issue filter and submit the search to look
  across matching projects before pagination. Publication filters still apply.
  Unverified discussion URLs and unavailable integrations are excluded from
  issue filters. Diagnostics do not change settings.
- Local discussion checks support topic IDs and viewtopic.php topic or post
  links. External and unsupported links are left unchecked.
- Download checks verify the item, category and enabled version in the database.
  They do not attempt file delivery or validate visitor permissions.

Optional Download Center integration
- Verified against the view, item and version rules in Download Center 1.3.5 and 1.3.10.
  Download Center is optional and is not a required Composer/container dependency.
- In the visual ACP editor, open Customize presentation and choose the Download
  Center item using its suggestion list or numeric item ID. Leave blank or enter
  0 to remove the assignment. Suggestions contain up to 500 eligible items;
  valid IDs beyond the suggestions can also be entered directly.
- Public cards show a Download button pointing to the item's Download Center
  page. They never point directly to an uploaded file, attachment or version
  delivery endpoint. Browsing the portfolio does not increment download counts.
- The Download Center handles actual file access, minimum-post rules, rate limits,
  delivery and download counting after the visitor opens the item page.
- View permission is checked before optional metadata is read or displayed. Only
  enabled, approved items in enabled categories are exposed. Administrators do
  not see pending items through this integration.
- The version badge uses the active current-version pointer. If that pointer is
  missing, disabled or belongs to another item, the newest enabled version by
  creation time and ID is selected, matching Download Center 1.3.5.
- No button/version appears for an item with no enabled version. The item page
  remains responsible for checking whether the chosen file is still available.
- Disabling/removing Download Center, denying view access, missing routes or an
  incompatible optional schema hides integration data while preserving mappings.
- Existing unavailable links can stay saved or be cleared; new unavailable item
  assignments are rejected before any submitted settings are saved.
- Only read queries are used. Results are batched and retained within the current
  visitor request; integration metadata is not put into the shared GitHub cache.
- Item mappings share the existing account-scoped presentation TEXT setting.
  No new database migration is required when updating from 0.4.0-dev.

Optional image and demonstration
- Open Customize presentation in the visual ACP repository manager.
- Image URL accepts a public, absolute HTTPS URL, up to 2,048 bytes. No image
  upload, server-side image download or image-file storage is added.
- A preview is requested by the administrator browser only when that presentation
  section is opened. Input changes are debounced; invalid URLs do not load.
- Demo URL accepts an absolute HTTP or HTTPS URL, up to 2,048 bytes, and opens
  in a new tab with noopener/noreferrer protections.
- Credential-bearing URLs, relative URLs, spaces, backslashes and executable
  schemes are rejected before any submitted settings are saved.
- Leave either field blank to remove it. Projects may have media without custom
  titles, descriptions or categories. Existing 0.3 project settings are preserved.
- Public and portal cards display proportionate images in compact frames, with
  lazy loading and no referrer header. Broken images hide their frame through
  the dedicated media script; the project text and buttons remain available.
- The image URL must serve an image that visitors can access without signing in;
  an HTML preview page or a host blocking external images may fail to display.
- Optional media shares the existing account-scoped presentation TEXT setting.
  No new database migration is required when updating from 0.3.0-dev.

Project presentation and categories
- Each project can have one optional category, title and description.
- In the visual ACP editor, type a category name or reuse a suggested category.
- Open Customize presentation to edit the title and description.
- Blank titles and descriptions use the current GitHub values. Clear the category
  to remove its assignment. Changes apply to both public-page and portal cards.
- Titles allow 160 characters, descriptions 1,200 and categories 80. Presentation
  is plain text, not HTML, and is stored separately from the GitHub API cache.
- All custom presentation shares a 60,000-byte TEXT setting, scoped by GitHub
  account. Other accounts and absent/off-page projects are preserved on save.
- Category suggestions come from saved assignments, including absent projects.
  The public category selector contains only categories in the displayed cards.
- Advanced lists mode leaves custom presentation unchanged; use the visual editor
  to update it. Save before changing ACP pages.

Repository manager
- The visual editor displays 40 repositories per page, including hidden projects.
- Show controls visibility; fork/archive filters and display limits still apply.
- Featured pins a project within the featured section.
- Order 0 uses automatic sorting; positive values are sorted ascending within
  each section. Featured projects are always placed before regular projects.
- Discussion accepts a positive topic number, a viewtopic.php link or an
  HTTP/HTTPS URL. An empty field removes the link. Topic existence and forum
  permissions are not checked by the editor; phpBB enforces access when opened.
- Search filters only the current editor page. Save before changing pages.
- Choose Advanced lists to edit the original text fields instead of visual rows.
- Settings for absent repositories and repositories on other pages are retained.
- Editor snapshots expire after one hour. Stale or incomplete forms are rejected.
- A username change ignores visual edits belonging to the previous account.

Synchronization
- The phpBB cron updates the catalog at the interval set in the ACP.
- Synchronize now uses saved settings. It can also populate the catalog when
  public display is disabled.
- The public page, portal and settings page read the saved catalog.
- GitHub API pagination is limited to 20 pages and a 20-second request budget.
- Each catalog page is requested with the ETag from the previous successful
  sync (If-None-Match). A 304 Not Modified page is rebuilt from the saved
  catalog. GitHub does not count an authenticated 304 against the primary rate
  limit, so with a token an unchanged catalog costs no API quota; without a
  token a 304 still counts, but skips the download. ETags are bound to a
  SHA-256 hash of the token and are discarded when the token changes.
- A complete successful catalog is stored by account in the forum database.
  Failed requests and phpBB cache purges preserve that catalog.
- A database lock prevents the cron and manual refresh from running concurrently.
  Failed automatic attempts wait at least 120 seconds. Both paths respect the
  retry deadline reported by GitHub when the API rate limit applies.
- The ACP shows the last successful sync, the latest attempt and its result.
- The ACP warns when no automatic sync has run for three intervals (at least
  one hour). phpBB runs scheduled tasks on board visits unless "Run periodic
  tasks from system cron" is enabled, so a quiet board can fall behind. The
  warning is not shown before the first attempt or while GitHub asked to wait.

Token
Leave the field blank to keep the saved token. Enter a value to replace it, or
select Remove saved token. The stored token is not returned to the HTML form.
The token remains in database TEXT storage; it is not encrypted at rest.

Public page
The page answers 404 Not Found while the extension is disabled in the ACP.
Cards take their accent from the repository language using GitHub's language
colours (PHP purple, JavaScript yellow, HTML orange, CSS violet, Python blue and
about 40 more); unknown languages use a neutral grey. The colour marks the card's
left border, a light background tint and the language dot, never text, so
contrast stays readable. Add a language in styles/all/theme/githubportfolio.css
with one line: .githubportfolio-card--lang-KEY, .githubportfolio-badge--lang-KEY,
.githubportfolio-lang--KEY { --gp-lang: #RRGGBB; } where KEY is the filter key.
The version written in a project's composer.json is the filled label beside the
card title. A different Download Center version stays among the small labels.
On the Ducatibox style the page and the Forum Portal block follow its dark and
light themes, including the switch between them without a page reload: the
colours come from that style's own variables (--dbx-*, --maincolor). Other
styles keep the prosilver colours.
Search matches displayed titles, original repository names and descriptions.
Search ignores case and accents: "relatorio" finds "Relatório". The ACP
repository search follows the same rule.
Visitors can combine text, category and language filters and sort by name,
last update, stars or portfolio order. Larger catalogs apply those controls to
all configured visible projects before paging. Smaller catalogs retain live
filtering in the browser. Featured projects stay ahead of regular projects.
C, C++ and C# use different filter identifiers.
The "name" order uses the displayed title, with natural number ordering, in the
default catalog order and in the visitor sort.
Discussion links to topics on this board use phpBB's board URL and session id
handling, the same base the ACP link diagnostics check.

Forum Portal block and page weight
The block is built only while the Forum Portal page renders, through its
mundophpbb.forumportal.controller_before_render event or, for portal versions
without that event, its route. Other forum pages only receive the navigation
link. The stylesheet and image script load only on the portfolio page and on a
portal page that shows the block.
Featured cards in portal sets how many of the block's cards may be featured
projects (0 to 12, default 2), within Number of cards in portal.

Code layout
- service/github_client.php: GitHub REST requests, pagination, time budget and
  rate-limit deadlines. No phpBB state.
- service/catalog_builder.php: publication rules (selection, hidden, forks,
  archives, featured, ordering, discussion links, portal block, ACP preview).
  No I/O.
- service/github_api.php: the facade used by the page, listener, cron and ACP:
  synchronization schedule and lock, persistent catalog and editor snapshots.
- controller/main_controller.php: public page. controller/acp_controller.php:
  ACP page, called by acp/main_module.php.
- styles/all/template/githubportfolio_card.html: the card shared by the public
  page and the Forum Portal block; presentation::template_row() fills it.

Regression commands (from the extension directory)
PHPBB_ROOT=/path/to/phpbb php tests/regression.php
PHPBB_ROOT=/path/to/phpbb php tests/render-regression.php
PHPBB_ROOT=/path/to/phpbb php tests/services-regression.php
PHPBB_ROOT=/path/to/phpbb php tests/storage-regression.php   (requires PHP SQLite3)
node tests/js-regression.cjs
node tests/media-regression.cjs
node tests/editor-regression.cjs
node tests/tabs-regression.cjs

Continuous integration
.github/workflows/tests.yml runs PHP lint and every suite on PHP 8.1 to 8.4
against phpBB 3.3.x, and EPV, on each push and pull request when this directory
is the root of a GitHub repository.

Download Center integration checks (requires PHP SQLite3; DC_REFERENCE is
optional and adds the comparison with the Download Center access rules)
PHPBB_ROOT=/path/to/phpbb DC_REFERENCE=/path/to/downloadcenter php tests/downloadcenter-regression.php
