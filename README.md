# Mazdandy Web Portal

Personal web portal of **Dwi Fajar Dandy Saputra** (brand: **Mazdandy**). It combines a QA-focused portfolio with an auto-content blog, an AI-powered CV reviewer, a TikTok video downloader, and a "Lab" folder of small browser-only tools.

## Overview

The static pages are built with plain HTML, CSS, and JavaScript (no heavy framework). The blog runs on PHP 8 + MySQL and pulls content from RSS/Atom feeds, paraphrases it with Google Gemini, and stores the result as draft or published articles. Everything is deployed on cPanel behind the canonical domain `https://loveonthe.cloud`.

## Features

**Portfolio & pages**
- Hero section with animated typography and call-to-action buttons
- About, work experience, skills, and contact sections
- Smooth scrolling and scroll-triggered animations

**Auto-content blog (PHP + MySQL)**
- RSS/Atom ingestion from many curated sources
- Similar-topic clustering, then AI paraphrasing of both merged and individual articles
- Category-based auto-publish (configurable), otherwise saved as draft
- Admin panel (HTTP Basic Auth) to run the pipeline, review/publish drafts, and manage sources
- Simple QC scoring to flag thin or incomplete drafts before publishing
- Public listing page with category filters and article detail pages

**Tools**
- AI CV reviewer with multi-language results (`cv-reviewer.html` + `cv-review.php`)
- TikTok video downloader (`tiktok-downloader.html`)
- Pulse — an editorial dashboard computed live from the database (admin-only)

**Lab (client-side only)**
- 50 small interactive tools plus a hub at `lab/index.php` (unit converters, generators, dev utilities, etc.)

## Blog Pipeline

1. **Crawl** — fetch new items from every active source, completing short feed content and missing images from the article page.
2. **Group** — cluster items whose titles share a topic (`merge_similarity`).
3. **Paraphrase** — send each cluster as one merged article and each ungrouped item on its own to Gemini; both paths produce original Indonesian articles.
4. **Publish** — articles in an `auto_publish_categories` category go live immediately; the rest are saved as drafts for review.

## Tech Stack

- HTML5, CSS3, Vanilla JavaScript
- PHP 8+ and MySQL (blog backend)
- Google Gemini API (article paraphrasing + CV review)
- Web Crypto / Web Audio / Canvas APIs (inside `lab/`)
- cPanel (PHP + MySQL + Cron); GitHub Pages via GitHub Actions for the static copies

## Project Structure

- [index.php](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/index.php): blog listing and article detail
- [admin.php](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/admin.php): admin panel (Basic Auth) — run pipeline, review, publish, manage sources
- [pulse.php](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/pulse.php): editorial dashboard (admin-only, Basic Auth)
- [portfolio.html](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/portfolio.html): portfolio profile page
- [cv-reviewer.html](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/cv-reviewer.html) / [cv-review.php](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/cv-review.php): AI CV reviewer (page + API endpoint)
- [tiktok-downloader.html](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/tiktok-downloader.html): TikTok video downloader
- [lab/](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/lab): client-side tools and hub (`lab/index.php`, `lab/lab.css`)
- [lib/](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/lib): blog backend (`helpers.php`, `rss.php`, `ai.php`, `pipeline.php`, `seo.php`) and configuration (`config.php`, `config.example.php`)
- [cron/](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/cron): cron entry point (`fetch-content.php`)
- [schema.sql](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/schema.sql): database schema
- [sitemap.php](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/sitemap.php) / [robots.txt](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/robots.txt): SEO (dynamic sitemap + crawler rules)
- [styles.css](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/styles.css) / [cv-reviewer.css](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/cv-reviewer.css): stylesheets
- [script.js](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/script.js) / [cv-reviewer.js](file:///Users/dfdandys/Documents/Project/Private%20Project/landing%20pages/cv-reviewer.js): client-side logic

## Configuration

Copy `lib/config.example.php` to `lib/config.php` and fill in the MySQL credentials, Gemini API key(s), admin credentials, categories, pipeline options, and RSS sources. `config.php` is gitignored and never committed.

Key options in the `pipeline` block:

- `auto_publish_categories`: categories published automatically by cron; everything else becomes a draft.
- `merge_similarity` / `merge_min_sources`: how aggressively similar titles are merged across sources.
- `items_per_source`, `min_words`, `article_words`: fetch volume and output length.

Set `seo.site_url` to `https://loveonthe.cloud` to lock the canonical domain, and fill `seo.google_site_verification` with the value from Google Search Console.

## SEO

- `robots.txt` allows the whole site except `admin.php`, `pulse.php`, `lib/`, `cron/`, and `schema.sql`.
- `sitemap.php` is generated dynamically (home, static pages, all Lab tools, categories, and published articles).
- Every page carries a canonical HTTPS URL, OpenGraph/Twitter tags, and JSON-LD structured data (`lib/seo.php`).

## Run Locally

The static pages can be served by any static server. Because `index.php`, `admin.php`, and `pulse.php` need PHP, use PHP's built-in server:

```bash
php -S 127.0.0.1:8000
```

Then open `http://localhost:8000`. Note that crypto-related Lab tools (Web Crypto, Wake Lock) require a secure context (HTTPS or `localhost`).

## Deployment

The primary site runs on cPanel (PHP + MySQL + Cron) under `https://loveonthe.cloud`. Upload the files to `public_html` and import `schema.sql`. The blog's automatic features need PHP, so they do not run on GitHub Pages; a GitHub Actions workflow (`.github/workflows/deploy.yml`) publishes the static copies to GitHub Pages. The `dothtaccess` file forces HTTPS and the canonical host.

## Purpose

To provide a clean, memorable personal web portal that showcases QA expertise, work history, and ways to get in touch — while quietly running an automated content pipeline in the background.
