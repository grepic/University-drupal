# Accessibility

This template is built to meet **WCAG 2.1 Level AA**, the standard the US Department of Justice adopted for state and local
government web content under ADA Title II (compliance dates in the rule: April 24, 2026 for public entities serving 50,000 people or more,
April 26, 2027 for smaller ones). Many RFPs also ask for WCAG 2.2 AA and Section 508; the items below cover both.

## What the template does

- Semantic HTML landmarks, one `h1` per page, skip link, visible focus, no keyboard traps.
- Color tokens checked for 4.5:1 text contrast in automated tests; designs re-skinned per brand keep the check.
- Forms: labels on every field, error summary with links, `aria-invalid`, no CAPTCHA (honeypot and time checks instead), works without JavaScript.
- Program finder, calendar and directory are plain HTML forms and tables; results announce their count (`role="status"`).
- Media: transcripts and captions fields on video, audio and oral histories; slides never move by themselves.
- Content checks when editors save (alt text, heading order, link text, tables, PDFs without an accessible version) and a weekly whole-site scan with a report for administrators.
- Documents: every PDF can carry an accessible alternative; the disclosures hub shows when each item was last updated.

## What a project still needs

- A manual audit with keyboard, NVDA/JAWS and VoiceOver of the final design and content before launch.
- An Accessibility Conformance Report (VPAT 2.5, WCAG edition) for the delivered site, filled from that audit.
- Captions and transcripts for the university's own videos, and accessible versions of its PDFs.
- Editor training on alt text, headings, link text and accessible documents.

## VPAT / ACR

Fill the VPAT 2.5 WCAG edition from the pre-launch audit. For each criterion state Supports, Partially supports or
Does not support with remarks; do not state conformance that the audit did not show.
