# CalcaTools — Optimization Deliverables

Source-of-record for changes shipped **live** to calcatools.com (a WordPress site
deployed via FTP/REST, not from this repo). Each `session-NN` folder contains the
report, diffs of the theme files, any new mu-plugins, and generated assets.

## Session 36 (final) — SEO 100 · Speed · GEO/AEO · AdSense readiness
See [`deliverables/session-36/SESSION-36-REPORT.md`](deliverables/session-36/SESSION-36-REPORT.md).

- Material Symbols icon font subset: **1.1 MB → 59 KB** (self-hosted, preloaded).
- Third-party JS (GTM / GA4 / AdSense / Ahrefs) delayed until interaction (crawlers excluded).
- Google Fonts CSS made non-render-blocking; fixed a broken `function_pi` math icon.
- Result: tool-page Performance **mobile 57→~89, desktop 85→99**; SEO **100**, Best Practices **100**.
