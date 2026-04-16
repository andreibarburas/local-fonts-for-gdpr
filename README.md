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

## License

GPL-2.0-or-later — see [LICENSE](LICENSE)

## Author

[andrei BARBURAS](https://barburas.com)
