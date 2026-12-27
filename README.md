# University-drupal

Modular Drupal 11 starter for university, college, school and community
college websites. Every feature is its own module, so a site switches on
exactly what an RFP asks for. City and government sites live in Gov-drupal.

*Česky níže.*

## How it works

- **uni_core** builds the content model of every `uni_*` feature module from
  its `*.uni_model.yml`: content types, fields, vocabularies with default
  terms, form and view displays and a listing page. Everything it creates
  depends on the feature module, so uninstalling the module removes it again.
  Uninstall is blocked while content of that feature exists.
- **Recipes** in `recipes/` are site profiles: a base recipe plus the features
  each kind of site usually needs.
- **uni_base** is a plain, accessible theme meant to be restyled per project.

### Features

| Module | What it adds |
|---|---|
| uni_accessibility (required) | Content check on save (alt text, headings, link text, tables), whole-site report `/admin/reports/uni-accessibility` with a weekly rescan, visible focus styles |
| uni_security (required) | Security headers, no generator tag |
| uni_seo | Meta and Open Graph tags, JSON-LD (Article, Event, FAQ, CollegeOrUniversity, EducationalOccupationalProgram, Course…); automatic titles with the content type, description and canonical link where missing, share image made from the title, X cards, breadcrumbs, /sitemap.xml with every language, and a Search and sharing box on node forms |
| uni_media | Alt text drafted on save from the file name (or an AI service, optional), Content → Alt text to check for automatic alt text, missing alt text and videos that need captions |
| uni_performance | Page cache for visitors (5 minutes), dynamic cache, BigPipe, CSS and JS aggregation, WebP for every image style, image fields shown through the large style |
| uni_search | Synonyms, JSON search API `/api/uni/search`, `/llms.txt` with services, departments, FAQs and news for AI assistants, search words report (`/admin/reports/uni-search`, no visitor data) |
| uni_redirects | Legacy URL redirects with CSV import (`drush uni:redirects-import`); `GET /api/uni/redirect?path=` for a headless frontend |
| uni_news | News articles with topics |
| uni_events | Events with upcoming listing and iCal feed `/events/calendar.ics`; department calendars `/events?department=12` |
| uni_departments | Offices (Admissions, Registrar, Financial Aid) and student services (Apply, Register for classes, Order a transcript); icon quick links on the home page |
| uni_directory | Faculty and staff directory |
| uni_documents | Documents, forms and reports library |
| uni_meetings | Board of Trustees and senate meetings, agendas and minutes |
| uni_alerts | Site-wide emergency banner |
| uni_bids | Procurement: bids and RFPs, closed automatically after the deadline |
| uni_faq | FAQ |
| uni_jobs | Job openings |
| uni_maps | Locations and a Leaflet map page `/map` |
| uni_workflow | Draft, review, published, archived; author and approver roles; "Unpublish on" date per page (cron) |
| uni_forms | Online forms defined one field per line (same syntax as uni-wordpress), file attachments, error messages, spam traps, stored submissions, email; routing by answer ("Pothole = roads@city.edu"), reference numbers residents track at `/request-status` (and `/api/uni/requests/{ref}`) with an email at each status change, limits for registrations, a submission can become a draft event, listing, business, story or facility booking; JSON API `/api/uni/forms/{id}` (JSON or multipart with files); any page can show a form |
| uni_analytics | GA4 with Consent Mode v2 and a consent banner; settings at `/admin/config/uni/analytics` |
| uni_newsletter | Email updates with topics (news, events, meetings, alerts), double opt-in, one-click unsubscribe, CSV export, webhook to GovDelivery/Mailchimp; "notify me": first publish of a mapped type calls the webhook and can email subscribers; `POST /api/uni/subscribe?_format=json` for a headless frontend |
| uni_multilingual | Core Language and Content Translation for every university type (Spanish added), shared dates and numbers, language switcher; "Machine translation button" block that loads Google Translate only when pressed |
| uni_sso | Staff sign-in with OpenID Connect (Entra ID, Okta, Google, Keycloak) with PKCE, or Shibboleth / SAML / CAS through the web server at `/sso/server` (mod_shib, mod_auth_mellon, mod_auth_cas); allowed domains, group-to-role mapping |
| uni_facilities | Parks, halls and rooms for rent: capacity, amenities, rates, hours, virtual tour, rental packet, booking link or form, map point; times already booked on the page and at `/api/uni/facilities/{id}/availability`; booking requests that refuse taken times, confirmed by email when staff publish them |
| uni_programs | Classes and recreation programs: dates, ages, fee, places, registration link or form with a limit |
| uni_boards | Boards and commissions: members, open seats, apply form, recent meetings |
| uni_donations | Ways to give: goal, progress bar, Donate and monthly giving links to an outside page (no payments on the site); sponsors and partners by level |
| uni_timeline | History milestones and a timeline block |
| uni_slides | Home page slides, accessible, no autoplay unless switched on (with Pause) |
| uni_social | Social profile links in the footer, plain share links on pages (no tracking scripts) |
| uni_testimonials | Student and alumni quotes; cannot be published without the person's consent |
| uni_gallery | Photo albums, video, audio, oral histories and stories with transcripts, in collections; stories need the person's consent before they are published |
| uni_stats | "By the numbers" figures band on the home page |
| uni_academics | Degrees and programs (Apply, Request information, Visit, catalog link, deadline), program finder `[uni_program_finder]` by level, format, college, interest and campus (no JavaScript), course catalog, centers and clinics, faculty profiles and Find an expert `[uni_experts]` |
| uni_audiences | Audience vocabulary on pages, services, news, events, programs, FAQ and documents; "Information for" menu `[uni_audience_nav]` |
| uni_calendar | Academic calendar by term `[uni_academic_calendar]` and `/academic-calendar/calendar.ics` |
| uni_disclosures | Required disclosures hub `[uni_disclosures]` (consumer information, Clery, Title IX, net price, accreditation, state authorization, ABA 509, FERPA) with update dates and a reminder after the review date |
| uni_crm | Request-information and other chosen forms sent to Slate, Salesforce or HubSpot with field mapping, program and UTM campaign; failed sends logged; settings at `/admin/config/uni/crm` |
| uni_portal | "Members only" switch on every content type, a Member role, node access grants that hide that content from listings, search and the API; its files move to the private file system (needs `$settings['file_private_path']` in `settings.php`) |

### Recipes

`uni_base`, `uni_full` (every feature on), `uni_headless` (read-only JSON:API for the Next.js front end), `uni_university`, `uni_college_or_school`, `uni_community_college`,
`uni_online_programs`, `uni_research_center`.

Page text can hold the same codes as WordPress shortcodes (`[uni_program_finder]`, `[uni_experts]`,
`[uni_disclosures]`, `[uni_academic_calendar]`, `[uni_audience_nav]`, `[uni_quick_links]`, `[uni_stats]`); the
"University Site codes" filter in Basic HTML replaces them.

Documents for proposals: `docs/ACCESSIBILITY.md` (WCAG 2.1 AA, Title II, VPAT/ACR), `docs/SECURITY.md` (HECVAT notes),
`docs/PERFORMANCE.md`.

## Quick start

```bash
composer install
vendor/bin/drush site:install minimal --db-url=sqlite://sites/default/files/.ht.sqlite -y
vendor/bin/drush recipe ../recipes/uni_university
vendor/bin/drush uni:features
```

Switching features:

```bash
vendor/bin/drush uni:enable uni_crm
vendor/bin/drush uni:disable uni_faq            # refuses while FAQ content exists
vendor/bin/drush uni:profile uni_online_programs --dry-run
vendor/bin/drush uni:demo web/modules/custom/uni_core/demo/northfield-university.json   # demo content (same file as WordPress)
vendor/bin/drush uni:import-site https://www.old-site.example.edu --limit=200 --dry-run   # copy pages from an old site + redirects
```

## Tests

`tests/run.sh` installs a throwaway SQLite site, applies the university recipe,
then the full recipe and runs `tests/smoke.php` (content model,
config schema, listings, iCal, alerts, bids, accessibility check, redirects,
search, JSON-LD, workflow, forms, analytics, members-only access, newsletter, translations, SSO with Shibboleth attributes, program finder, experts, academic calendar, disclosures, CRM, uninstall guard). CI runs it on PHP 8.3 and 8.4.

---

## Česky

Modulární startovací šablona Drupal 11 pro weby amerických univerzit, vysokých
škol, fakult a community colleges (weby měst jsou v Gov-drupal). Každá
funkčnost je samostatný modul, takže se pro každou zakázku zapne jen to, co
požaduje.

- `uni_core` podle souboru `*.uni_model.yml` vytvoří typy obsahu, pole,
  taxonomie, zobrazení a výpis. Při odinstalaci modulu se vše zase odstraní;
  dokud existuje obsah, odinstalaci nepustí.
- Recepty v `recipes/` jsou profily typů webů.
- Přepínání: `drush uni:enable`, `drush uni:disable`, `drush uni:profile`.
- Testy: `tests/run.sh`.

## Designy

Šablona má 4 designy se stejným HTML, v css/designs.css. Vybírají se v Vzhled → Nastavení → (téma) → Design; recepty nastaví výchozí design podle typu webu. Barvy a písma odpovídají Next.js šabloně a splňují kontrast WCAG 2.1 AA.
