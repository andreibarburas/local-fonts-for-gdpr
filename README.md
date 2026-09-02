# Local Fonts for GDPR

A WordPress plugin that downloads Google Fonts to your own server, eliminating third-party font requests and keeping your site GDPR compliant.

## Features

- **Auto mode** — transparently intercepts Google Fonts enqueues on every page load and serves them locally from the first request onwards
- **Manual mode** — scan any URL on your site to discover Google Fonts, then download each font set explicitly; recommended for production
- **Disabled mode** — plugin inactive, Google Fonts load remotely as normal
- Downloads '.woff2' font files and generates a local '@font-face' CSS file
- Caches download results for 30 days (transient-based)
- Activity log with the last 50 events
- One-click "Clear All" to wipe all locally stored fonts

## Requirements

- WordPress 6.0 or higher
- PHP 8.0 or higher
- Outbound HTTPS access from your server to 'fonts.googleapis.com' and 'fonts.gstatic.com' (needed for the initial download only)

## Installation

1. Download the latest release zip from [Releases](https://github.com/andreibarburas/local-fonts-for-gdpr/releases)
2. In your WordPress admin go to **Plugins → Add New → Upload Plugin**
3. Upload the zip and activate
4. Go to **Settings → Local Fonts** to configure

## Usage

### Auto mode

Enable **Auto** in Settings → Local Fonts. Google Fonts URLs enqueued by your theme or plugins will be intercepted on the first uncached page load, downloaded to '/wp-content/uploads/local-fonts-for-gdpr/', and served locally from that point on.

### Manual mode

1. Enable **Manual** in Settings → Local Fonts
2. Enter a URL from your site in the **Scan & Download** panel (defaults to the homepage)
3. Click **Scan** — the plugin fetches the page and lists all Google Fonts URLs found
4. Click **Download** next to each font set
5. Repeat for other URLs if your site loads different fonts on different pages

### After downloading

Your theme's Google Fonts '<link>' tags are automatically rewritten to point to the local copies. No theme changes needed.

## How it works

1. Fetches the Google Fonts CSS URL with a modern 'User-Agent' header so Google returns 'woff2' format
2. Parses all '@font-face' blocks from the response
3. Downloads each '.woff2' file to '/wp-content/uploads/local-fonts-for-gdpr/<hash>/'
4. Writes a local 'fonts.css' with updated 'src:' URLs pointing to your server
5. Replaces the original Google Fonts enqueue handle with the local CSS URL

## FAQ

**Does this work with page caching?**
Yes. Once fonts are downloaded, the local CSS file is served directly. In Auto mode the interception only triggers on the first (uncached) request.

**What if my theme changes its fonts?**
Use the **Re-sync** / **Clear All** button and re-scan. In Auto mode new URLs are detected automatically on the next uncached load.

**Does this cover fonts loaded via '@import' inside a stylesheet?**
The scanner detects '@import' rules in HTML. Imports buried inside a separately hosted CSS file are not currently followed.

---

## About Author

Hi, I'm [Andrei Barburas](https://barburas.com). By day, I work at the intersection of information management, intelligence gathering, and human cyber risk; designing systems that make sense of complexity and surface what usually stays unseen, drawing on a background in counter-terrorism research and the behavioral patterns behind radicalization and digital vulnerability. I also lecture in Ethics, Communication Management, and Cross-Cultural Management, and write and teach courses on psychology, culture, and critical thinking.

This corner of GitHub is the other side of that same instinct. I build a small collection of free, open-source tools for people who self-host: a suite of [Android Apps](https://github.com/stars/andreibarburas/lists/android-apps) designed around Nextcloud and selfhosters, along with [Home Assistant Apps](https://github.com/andreibarburas/hassio-apps) and a handful of [Wordpress Plugins](https://github.com/andreibarburas/lists/wordpress-plugins).

I started making these because I wanted something the existing options didn't offer; small, focused tools that fit my own self-hosted setup instead of forcing me to compromise. No ads, no tracking, GPLv3 licensed where applicable, and built to work with the tools people already run at home.

## AI Usage

I'm open about the fact that I use AI throughout development. It genuinely helps me move faster and build things I wouldn't otherwise have time for as one person. But AI doesn't replace the actual work; I still spend the evenings figuring out what something should actually do, testing it against real setups and edge cases, and tracking down the inevitable weird bugs. AI is a tool I use, not a shortcut around the thinking.

## Support

If my work saves you time, a small tip means a lot:

- ⭐ **Donate via Bunq (my bank):** [bunq.me/barburasdonations](https://bunq.me/barburasdonations?description=Donation%20from%20Github)
- 🐈‍⬛ **GitHub Sponsors:** [github.com/sponsors/andreibarburas](https://github.com/sponsors/andreibarburas)
- ☕ **Buy me a coffee:** [buymeacoffee.com/barburas](https://buymeacoffee.com/barburas)
- 🌐 **Website:** [barburas.com](https://barburas.com)
- 🐛 **Issues & feature requests:** [open an issue](/issues)

## Links

- [Play Store](https://play.google.com/store/apps/dev?id=6842866278906089090) [![Google Play Store](https://img.shields.io/badge/Google_Play-414141?logo=google-play&logoColor=white)](https://play.google.com/store/apps/dev?id=6842866278906089090)
- [r/BarburasLab](https://reddit.com/r/barburaslab) ![Subreddit subscribers](https://img.shields.io/reddit/subreddit-subscribers/BarburasLab?style=flat&logo=reddit&link=https://reddit.com/barburaslab)
- [Privacy Policy](https://barburas.com/privacy-policy/) [![License: GPL v3](https://img.shields.io/badge/License-GPLv3-purple.svg)](LICENSE)

## Other work on Github

- [Android Apps](https://github.com/stars/andreibarburas/lists/android-apps)
- [Home Assistant Apps](https://github.com/andreibarburas/hassio-apps)
- [Wordpress Plugins](https://github.com/stars/andreibarburas/lists/wordpress-plugins)

## License

All my work is licensed under the [GNU General Public License v3.0](LICENSE).

You are free to use, study, modify, and redistribute this software, provided that any distributed modifications are also licensed under GPL v3 and the source code remains available.

---

*by [andrei BARBURAS](https://barburas.com)*