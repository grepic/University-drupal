# Security

Notes for answering security questionnaires such as **HECVAT** (Higher Education Community Vendor Assessment Toolkit) and
for a university's application security review. They describe the template; hosting, monitoring and incident response
depend on the hosting contract and must be answered per project.

## Application

- No student records (FERPA) are stored by default. Form answers are stored only where a form is set to keep them; file uploads go to a protected folder that blocks direct access (Drupal: private files) and are served only to logged-in staff.
- Request-information forms send to the CRM over HTTPS only; failures are logged without the answers.
- Staff sign-in: OpenID Connect with PKCE and state/nonce checks, or Shibboleth / SAML / CAS through the web server. Server attributes are read only from server variables, never from HTTP headers a visitor could send. Group-to-role mapping only adds roles.
- Security headers (CSP-compatible markup, HSTS, X-Content-Type-Options, Referrer-Policy, Permissions-Policy), login rate limiting, no user enumeration, XML-RPC off (WordPress).
- Inputs validated server side; output escaped; nonces or form tokens on every state-changing request.
- Analytics load only after consent (Consent Mode v2); no third-party scripts by default.
- Dependencies: no runtime Composer or npm packages beyond the CMS and framework. Automated dependency updates (Dependabot) can be switched on per repository.

## Data

- The university owns all content and data. Export: CMS export plus CSV of form entries.
- Retention of form entries and newsletter consent records is set per project.

## Per project (hosting)

- Hosting provider and region, SOC 2 report of the host, backups and restore tests, uptime SLA, WAF/CDN, vulnerability scanning, incident response and breach notification times, access control for administrators (SSO + MFA).
