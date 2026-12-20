# Performance

Targets used in testing: Largest Contentful Paint under 2.5 s, Cumulative Layout Shift under 0.1, Interaction to Next
Paint under 200 ms on a mid-range phone (Core Web Vitals "good").

- Server-rendered HTML; pages work without JavaScript. No jQuery, no sliders that load by default, no web fonts by default (system font stack).
- Images: responsive sizes and lazy loading below the fold; editors are asked for alt text.
- Third-party scripts (analytics, translate, maps) load only after consent or a click.
- Caching: page cache at the host or CDN; Next.js pages revalidate on a schedule (`REVALIDATE` seconds).
- Program finder, directory and calendar are filtered on the server, so large catalogs do not ship to the browser.
