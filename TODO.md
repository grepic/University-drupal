# TODO – šablony pro weby univerzit (University-wordpress, University-drupal, University-next)

Kontrolní seznam toho, co je hotové a co chybí. Platí pro všechny tři platformy.
Odškrtávat průběžně. Konkrétní data ze zakázek sem nepatří (repozitáře jsou veřejné).
Weby měst jsou v Gov-*, restaurace v Rest-*.

Legenda: **WP** = University-wordpress, **D** = University-drupal, **N** = University-next.

## 1. Funkce (moduly, které jdou zapnout a vypnout)

### Hotovo
- [x] Designy: 4 přepínatelné designy se stejným HTML (20. 12.) – WordPress: Vzhled → Editor → Styly; Drupal: Vzhled → Nastavení → Design (recepty volí výchozí); Next: UNI_THEME. Barvy jsou v Next themes.css, do WP a Drupalu je převádí tools/designs.py (kopie ve složce grepic-sablony/tools), kontrast WCAG AA hlídají testy.
- [x] Automatické SEO (20. 12.): titulky s typem obsahu, popisek a canonical, obrázek ke sdílení z titulku, X karty, drobečková navigace, /sitemap.xml se všemi jazyky, box „Search and sharing“ – uni_seo
- [x] Alt texty při uložení (název souboru, volitelně AI) a seznam Obsah → Alt text to check, videa bez titulků – uni_media
- [x] Rychlost: page cache, BigPipe, agregace CSS a JS, WebP ve všech stylech obrázků – uni_performance
- [ ] robots.txt: doplnit řádek Sitemap: https://domena/sitemap.xml při nasazení
- [x] Obory a programy s Apply / Request info / Visit, odkaz do katalogu, termín přihlášky – WP, D, N
- [x] Vyhledávač programů: úroveň, forma, fakulta, oblast zájmu, kampus, klíčové slovo, bez JavaScriptu – WP, D, N
- [x] Katalog předmětů, centra a kliniky, profily vyučujících, „Find an expert“ pro média – WP, D, N
- [x] Navigace podle publika (budoucí, transfer, postgraduál, dospělí, vojáci, mezinárodní, současní studenti, rodiče, absolventi, zaměstnanci, návštěvníci) – WP, D, N
- [x] Akademický kalendář po semestrech s odběrem .ics – WP, D, N
- [x] Povinná zveřejnění (consumer information, Clery, Title IX, net price, akreditace, state authorization, ABA 509, FERPA) s datem aktualizace a upozorněním po termínu revize – WP, D, N
- [x] Request information do CRM (Slate, Salesforce, HubSpot) s mapováním polí, programem a UTM; záznam chyb – WP, D, N
- [x] SSO: OpenID Connect a Shibboleth / SAML / CAS přes webový server – WP, D, N
- [x] Převzato ze společného základu: novinky, akce, služby pro studenty, adresář, dokumenty, zasedání rady, nákup (bids), FAQ, práce, formuláře s přílohami a sledováním, prostory k pronájmu, celoživotní vzdělávání, dary a sponzoři, média a orální historie, čísla, timeline, slidy, sociální sítě, newsletter, vícejazyčnost, GA4 se souhlasem, workflow, portál, přístupnost s týdenním skenem, llms.txt, přesměrování, demo soubor a import starého webu – WP, D, N

### Chybí
- [ ] Napojení katalogu přes API (Acalog, Coursedog, CourseLeaf) místo ručního zadávání předmětů – WP, D, N
- [ ] Import akcí z Localist / Trumba / 25Live – WP, D, N
- [ ] Kampusová mapa (Concept3D) a virtuální prohlídka (YouVisit) jako vložení se souhlasem – WP, D, N
- [ ] Výstrahy z Rave / Everbridge (RSS nebo CAP feed) automaticky do banneru – WP, D, N
- [ ] Podweby fakult s vlastními barvami a menu (WordPress multisite, Drupal Group nebo Domain) – WP, D
- [ ] Kalkulačka nákladů a „cost of attendance“ tabulky podle bydliště a formy – WP, D, N
- [ ] Příběhy studentů s filtrem podle programu – WP, D, N
- [ ] Překlad rozhraní do španělštiny (.po, interface translation) – WP, D
- [ ] N: UTM kampaně a program z formulářů v Next do CRM (teď je posílají jen stránky WP a Drupalu) – N
- [ ] N: samostatné filtry kampus a fakulta ve vyhledávači programů (teď jedna nabídka „obor nebo fakulta“) – N
- [ ] N: odběr akademického kalendáře .ics (WP a Drupal ho mají) – N

## 2. Testy a kvalita
- [x] Unit a integrační testy WP (MySQL v CI), phpcs – WP
- [x] Smoke test instalace z receptu (704 kontrol) – D
- [x] Vitest, build a kontrola stránek v CI – N
- [ ] Automatický test přístupnosti (axe nebo Pa11y) a Lighthouse CI – WP, D, N
- [ ] Playwright: vyhledávač programů, request information, přepnutí jazyka – WP, D, N

## 3. Infrastruktura a provoz
- [ ] Repozitáře přepnout na soukromé (jen Marek v nastavení GitHubu)
- [ ] Hosting: Pantheon nebo Acquia (Drupal), WP VIP nebo Pantheon (WordPress), Vercel nebo Node v Dockeru (Next); nebo u univerzity
- [ ] Dev, test, live a nasazení z GitHub Actions
- [ ] Vyplněný HECVAT Lite a VPAT/ACR po auditu (podklady v docs/)
- [ ] Zálohy, monitoring, Sentry, runbook předání
- [x] Dependabot zapnutý 20. 12. na Markovo ano (balíčky týdně, nejvýš 5 PR; GitHub Actions měsíčně)

## 4. Obchod a nabídky
- [ ] Koncepční demo podle plného zadání FSU ITN 6862-6 (zadání je za přihlášením v JAGGAERu)
- [ ] Ceník a SLA pro univerzitní nabídky

## Design (modern skin, Dec 2026)

The look is shared by WordPress, Drupal and Next.js: utility bar, header with
main task button, picture hero with search, "I want to…" tiles over the hero,
cards with pictures and date stamps, figures band and a full footer (classes
`k-*`). Each design changes colours, fonts, corner radius, hero layout and the
artwork. Layout patterns follow current award-winning sites (no copying):
West Palm Beach and Richland County (Granicus Website of the Year), Port St.
Lucie, Boston.gov brand, Carnegie Mellon (Webby 2026), the UW homepage case
study, Forage Kitchen and the Owner.com 2026 restaurant list.

- Fonts: bundled, SIL Open Font License (licence next to each file).
- Pictures: drawn in code, ours to ship. A post's own photo replaces the
  picture on its card.
- Regenerate: `tools/skin.py`, `tools/wpskin.py`, `tools/drskin.py` (kept with
  the project files, not in this repo).
