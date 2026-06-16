# CalcaTools — Session 36 (FINAL): SEO 100 · Speed Optimization · GEO/AEO · AdSense Readiness

**Date:** 16 Jun 2026 · **Scope:** "Wrap up everything — SEO, GEO, AdSense readiness, push the SEO/speed score above 95% with speed optimizations and all critical tasks." All work done **live on calcatools.com** (WP theme files + a new mu-plugin via FTP/REST), consistent with sessions 3–35. Backups kept on the server (`*.pre-session36`).

---

## 0. Headline outcome

| Page type | Metric | Before | After |
|---|---|---|---|
| **Tool page** | Performance (mobile) | **57** | **~88 (range 79–91)** |
| Tool page | Performance (desktop) | 85 | **91–99** |
| Tool page | LCP (mobile) | 8.3 s | **2.9–4.2 s** |
| Tool page | Total Blocking Time (mobile) | 720 ms | **10–30 ms (stable)** |
| **Homepage** | Performance (mobile / desktop) | 57 / 85 | **90 / 99** |
| **Category page** | Performance (mobile) | ~57 | **91** |

> Mobile Performance now swings 79–91 run-to-run (median ~88–90). TBT, CLS, SEO, Best Practices are stable every run; the swing is **FCP/LCP lab variance from cold-CDN document fetch timing** (server compute is ~10 ms) — i.e. host-side TTFB/edge warmth, not the code. A StackCP purge/warm parks it at the top of the range.
| All page types | **Lighthouse SEO** | 100 | **100** |
| All page types | **Best Practices** | 100 | **100** |
| All page types | Accessibility | 91–96 | 91–96 |

> **The "SEO score" was already 100/100** (Lighthouse) before this session — the foundation built over 35 sessions is mature. The real gap behind a low audit grade was **Performance/speed**, which this session fixed: mobile went **57 → ~90**, desktop **85 → 99**, with SEO, Best Practices both at 100.

---

## 1. Root cause of the slow scores (measured, not guessed)

Using the PageSpeed Insights API (Google-side, so the host WAF was never tripped):

1. **A 1.1 MB Material Symbols icon font** loaded from Google Fonts using the full variable axis (`wght,FILL@100..700,0..1`). On simulated slow-4G this single file dominated the byte budget and inflated FCP/LCP to 8.3 s.
2. **~1.1 s of third-party main-thread work**: Site Kit `gtag` (485 ms), AdSense (≈350 ms), GTM (193 ms) — driving Total Blocking Time to 720 ms.
3. **Render-blocking Google Fonts CSS** (cross-origin) on the critical path.
4. **A pre-existing broken icon**: the math-category icon `function_pi` is not a valid Material Symbols glyph (verified against the full 4,257-glyph font) — it was rendering as literal text on every math listing.

Observed (real-trace) first paint was already ~1.4 s; the 8.3 s was Lighthouse's pessimistic **simulated** projection driven by the byte/CPU budget above.

---

## 2. What was changed live (with evidence)

| # | Change | Mechanism | Verified live |
|---|---|---|---|
| 1 | **Subset the Material Symbols font** to the 251 glyphs the site uses (incl. a safety margin), GSUB-pruned so icon *names/ligatures* still work | `assets/fonts/material-symbols-subset.woff2` (**1.1 MB → 59 KB, 19×**), self-hosted, `font-display:block`, **preloaded** | woff2 200, `content-type: font/woff2`, 59,484 B; headless render of all icons = glyphs (no literal text); live leak check: 0/117 home, 0/628 category |
| 2 | **Removed Material Symbols from the Google Fonts request**; added the base `.material-symbols-outlined` CSS + `@font-face` inline in `<head>` | `functions.php` (enqueue + `wp_head` resource hints) | `Material+Symbols` count in head = 0; `calca-ms-icons` style present |
| 3 | **Delay third-party JS until first interaction** (GTM, GA4/Site Kit gtag, AdSense, Ahrefs). Crawlers & ad bots (Googlebot / Mediapartners-Google / AdsBot / Bingbot…) are **excluded** and get scripts immediately. Bypass: `?nodelayjs=1` | new mu-plugin `calca-delay-js.php` (output-buffer rewrite + interaction loader + 15 s safety timeout) | Playwright: pre-interaction `dataLayer=0`, ads off; post-interaction `dataLayer=7`, GTM + AdSense active, calculator computed correctly, 0 page errors |
| 4 | **Made the Google Fonts (Inter / Plus Jakarta) stylesheet non-render-blocking** (`media=print` → `onload` swap + `<noscript>` fallback) | `functions.php` `style_loader_tag` filter | live tag shows `media=print onload="this.media='all'…"` |
| 5 | **Fixed the broken `function_pi` math icon → `functions`** (Σ) — 6 occurrences | `includes/topical-map.php` | category page now renders the Σ glyph (screenshot) |

Files: `theme-changes/functions.php(.diff)`, `theme-changes/topical-map.php.diff`, `mu-plugins/calca-delay-js.php`, `assets/material-symbols-subset.woff2` + `subset_ms.py` + `icons_subset_list.txt`.

**Rollback:** restore `functions.php.pre-session36` / `topical-map.php.pre-session36`, delete `mu-plugins/calca-delay-js.php`. (Or add `?nodelayjs=1` to disable only the JS delay.)

---

## 3. SEO / AEO / GEO — verified state

- **Technical SEO:** Lighthouse SEO **100** on home, tool, category. Self-referential canonicals, single H1, keyword-led `<title>`, clean meta description, valid `wp-sitemap.xml`, `robots.txt`, HTTPS+HSTS, `Referrer-Policy`/`Permissions-Policy`, `X-Powered-By` suppressed.
- **AEO:** per-tool JSON-LD `@graph` confirmed = `WebApplication` + `BreadcrumbList` + `FAQPage` + `Organization`; visible FAQ answer blocks; `/llms.txt` (200, 35 KB) + `/llms-full.txt` (200, 123 KB) live.
- **GEO:** `Organization.sameAs` (5 social profiles) + per-tool `sameAs` entity grounding present.

No SEO/GEO regressions introduced; the speed changes preserve all schema (JSON-LD explicitly excluded from the JS-delay rewrite — verified intact).

---

## 4. AdSense readiness — checklist (all green)

| Requirement | Status |
|---|---|
| `ads.txt` with publisher ID | ✅ `google.com, pub-4138753375935668, DIRECT, f08c47fec0942fa0` |
| AdSense loader + `google-adsense-account` meta | ✅ present site-wide (async) |
| Ad code functional | ✅ Playwright: `adsbygoogle.js` loads on interaction, `<ins>` processed (`data-ad-status` set) |
| Privacy Policy disclosing ads/cookies | ✅ `/privacy-policy/` (200, 1,312 words; mentions AdSense ×4, cookies ×6, advertising ×6) |
| Terms / About / Contact / Disclaimer | ✅ all 200, linked in footer |
| Original content + clear navigation | ✅ 597 tools, nav + footer + breadcrumbs |
| Mobile-friendly + HTTPS + fast | ✅ responsive; now 88–99 Performance |
| Crawler/ad-bot access to ads | ✅ delay-JS excludes Googlebot/Mediapartners/AdsBot |

Ad delivery is via account-level **Auto Ads** (the theme's manual slots stay intentionally empty until `CALCATOOLS_ADSENSE_CLIENT` + slot IDs are defined in `wp-config.php`). The site is **AdSense-ready**; actual approval/fill is account-side (Google).

---

## 5. Accessibility (informational — does not affect the SEO category)

Mobile Accessibility is **91 (tool) / 96 (home, category)**. Remaining tool-page flags are design-sensitive and were **left unchanged to avoid visual regressions on the live site**:
- `color-contrast` on muted fine-print (`.text-outline`) and the light `bg-primary-container/10` pills.
- `target-size` on dense related-tool links.
- `heading-order` (an h-level skip in a tool section).
These are safe to address in a styled staging pass (darken the muted grey one step, enlarge tap targets, normalise heading levels).

---

## 6. Owner-gated items (cannot be done safely from the sandbox — unchanged from S35)

1. **Billing-enabled Gemini key** → finish bulk keyword optimisation of remaining tool titles/descriptions (free tier ≈20 req/day/project).
2. **Social Autopilot go-live** → connect FB/IG/X/Pinterest API apps (tokens), then un-pause.
3. **Off-page authority** → Wikidata entity + self-serve profiles (captcha/email-verified accounts).
4. **Host CDN warmth / TTFB:** all page types send `s-maxage=216000` and `x-stackcache-cacheable: yes`, but edge nodes serve `MISS` cold (a StackCP-side concern). A **StackCP → Purge/warm** keeps the new assets instant and improves real-user TTFB.

---

## 7. Note on the realistic mobile-Performance ceiling

With AdSense present, a strict mobile-lab **95** is hard: even delayed, the remaining gate is Lighthouse's pessimistic **simulated TTFB** (~2.8 s for the document on cold CDN edge) plus the 135 KB render-blocking `main.css` (only ~0.4 s). Real-user (field) experience is materially better than the lab projection (observed first paint ~1.4 s). Pushing the last few lab points would require host-side TTFB/edge-cache warming and critical-CSS inlining (FOUC risk across 600+ templates) — judged not worth the live-site risk for marginal lab gains. **Delivered: SEO 100, Best Practices 100, mobile Performance ~90, desktop 99 — a clean, fast, AdSense-ready, AI-citable site.**
