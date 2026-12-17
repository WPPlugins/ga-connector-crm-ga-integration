=== GA Connector – CRM & GA integration ===
Contributors: gaconnector
Tags: attribution, utm, lead tracking, crm, salesforce
Requires at least: 5.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Track the lead source of every lead (UTMs, campaigns, keywords) and see it in your CRM. First-party tracking that survives ad blockers.

== Description ==

Which campaigns, ads, and keywords actually bring in revenue? GA Connector shows you on every lead and deal in your CRM.

= Why marketers use GA Connector =

* **See the true source of every deal.** Every lead and closed deal in your CRM shows the campaign, keyword, and ad that created it.
* **Tracking that survives ad blockers and browser privacy features.** Third-party scripts get blocked; this plugin runs first-party, through your own domain and server, so it keeps working.
* **Every traffic source covered.** Google Ads, Facebook Ads and other paid channels, plus organic, social, referral, and email.
* **Marketing ROI without the enterprise price tag.** Report revenue by campaign, channel, and keyword. No full-blown attribution suite required.
* **GDPR-ready.** The plugin captures nothing about the visitor on your server as the page loads. If you load tracking through your consent banner or Google Tag Manager, it runs only after they allow it.

= Requires a GA Connector account =

The plugin is free with no locked or trial-limited features; the [GA Connector service](https://gaconnector.com/) it connects to is a paid subscription with a 30-day free trial. Full details in **External services** below.

= What you'll see in your CRM for each lead and deal =

* First-click and last-click attribution: channel, source, campaign, keyword, ad content, and landing page.
* All UTM parameters (source, medium, campaign, term, content) and click IDs like `gclid`.
* Visitor details: location, device, browser, pages visited, and time on site.

= How it works =

The plugin runs two kinds of GA Connector tracking, on their own or together.

**Smart tracking: no changes to your forms**

Available for Salesforce, Zoho CRM, Pipedrive, and Close.

* A visitor lands on your site, and the tracker records the page they landed on and where they came from, read in the visitor's browser.
* The GA Connector tracker loads from your domain instead of a third-party one, so ad blockers and browser privacy features leave it alone.
* Page views and lead details are sent to your own site first, then relayed securely to GA Connector.
* GA Connector then finds the lead in your CRM and syncs the attribution data to it, so you can see what's driving revenue.

**Cookie-based tracking: works with most CRMs**

Works with most CRMs and forms, including Salesforce, Zoho CRM, Pipedrive, and Close.

* The cookie-based script also loads from your own domain, and your site relays its requests to GA Connector.
* GA Connector works out where the visitor came from and sends that attribution back to the visitor's browser, where it's saved in cookies on your site.
* You add hidden fields to your forms. The plugin fills them from those cookies, so the attribution reaches your CRM when the visitor submits your form.
* No connection to your CRM required: the attribution reaches it with each form submission.

= Key plugin features =

* Runs from your own domain, at a web address unique to your site, so ad blockers can't block it everywhere at once.
* Works with your consent banner or Google Tag Manager, which then decide when tracking runs.
* Works with any caching setup, including full-page caching.
* Picks the right tracking type for your account when you connect.
* Works with most CRMs and forms.

= Powered by the GA Connector service =

* Records where each visitor came from: the campaign, source, keyword, referrer, device, and location.
* Follows a visitor across multiple visits and your different domains.
* Links that history to the leads, contacts, and closed deals in your CRM.
* Reports on which marketing sources actually generate revenue, broken down by campaign, channel, and keyword.

GA Connector is a full attribution and reporting product; this plugin is the first-party connection to it.

= Supported CRMs and forms =

GA Connector works with most CRMs and forms, including Salesforce, HubSpot, Zoho CRM, Pipedrive, Microsoft Dynamics, Close, SugarCRM, and Insightly, and forms such as Contact Form 7, Gravity Forms, Ninja Forms, HubSpot Forms, and Salesforce Web-to-Lead. See [the full list](https://gaconnector.com/supported-software/), and **How it works** above for which tracking type suits your CRM.

== Installation ==

1. Sign up (or log in) at [gaconnector.com](https://gaconnector.com/) and copy your API key from the GA Connector setup wizard.
2. Upload the `ga-connector-crm-ga-integration` directory to `/wp-content/plugins/`, or install the plugin from the WordPress plugins screen.
3. Activate the plugin in Plugins → Installed Plugins.
4. Open the new **GA Connector** menu in wp-admin, paste your API key, and save. This completes the tracking step of the setup wizard. The plugin picks the tracking type that suits your GA Connector account, and you can change it under **Tracking type**.
5. If you use smart tracking, go back to the setup wizard and connect your CRM. With cookie-based tracking, add the hidden fields to your forms instead.

== External services ==

This plugin acts as a first-party, server-side proxy to the [GA Connector tracking service](https://gaconnector.com/). If you choose cookie-based tracking, the plugin proxies GA Connector's cookie-based tracking the same way.

= What the service provides =

GA Connector records where your website visitors came from (UTM parameters, referrer, gclid, device, geolocation, etc.) and links that attribution to leads and closed deals in your CRM. On your behalf, the service stores each visitor's full attribution history across visits and your domains, enriches your CRM records with that data, and generates the reporting dashboards that attribute revenue to sources and campaigns. GA Connector is a full analytics/attribution product, not a licensing, validation, or storefront mechanism.

= Why the plugin requires it =

All of the processing above (storage, attribution, cross-domain tracking, CRM enrichment, and reporting) happens in the GA Connector service; the plugin has no local equivalent of that functionality. The plugin's role is to capture tracking signals first-party on your server and relay them. Without a GA Connector account and API key the plugin has nothing to relay to, so it is not functional on its own (beyond its settings screen).

= What runs where =

* **In the plugin, on your site:** the settings page, the tracking scripts served from your own domain, the code that fills the hidden fields in your forms, and your settings (API key, tracking type, consent option, and your other domains).
* **In GA Connector:** working out where each visitor came from, storing that history, sending it to your CRM, and the revenue reports.

= When your site connects to the service, and what is sent =

Your site connects to GA Connector at [track.gaconnector.com](https://track.gaconnector.com):

* **When you save your API key or open the settings page**, to check the key against your GA Connector account. No visitor data is sent.
* **To get the tracking script**, which your site then serves from your own domain. No visitor data is sent.
* **When a visitor views a page.** Your site sends the page address, where the visitor came from, their browser and device, their IP address, and a random visitor ID. If they type an email address into a form, only a scrambled (hashed) copy of it is sent.

If you load tracking through your consent banner or Google Tag Manager, none of this happens until the visitor accepts.

= Cookie-based tracking (optional) =

If you use cookie-based tracking, your site also connects to GA Connector at [gacjs.com](https://gacjs.com/):

* **To get the cookie-based script**, which your site then serves from your own domain. No visitor data is sent.
* **When a visitor views a page.** Your site sends the page address, where the visitor came from, their browser, and their IP address, so GA Connector can work out the traffic source and location. These visits count toward your account's usage.

The result is saved in cookies on your site and filled into hidden fields in your forms. It reaches your CRM only when the visitor submits a form.

= Account, terms, and privacy =

A GA Connector account and API key are required. GA Connector is a paid subscription service; a 30-day free trial (no credit card required) is available at [gaconnector.com](https://gaconnector.com/). Use of the service is subject to GA Connector's [Terms of Service](https://gaconnector.com/about-us/terms.php) and [Privacy Policy](https://gaconnector.com/about-us/privacy-policy). For details on data handling and GDPR, see the [GDPR guide](https://gaconnector.com/docs/gdpr-and-gaconnector/).

= Consent =

The plugin adds nothing about the visitor to your pages when they're built. Cookies are set only once the tracking script runs in the visitor's browser, which by default is as soon as the page loads.

To wait for consent, turn on **Consent banner and GTM** in the settings, so tracking loads only when your consent banner or Google Tag Manager allows it. Nothing about the visitor is stored or sent until they accept. This covers both smart and cookie-based tracking.

== Frequently Asked Questions ==

= Is the plugin free? Do I need a paid account? =

The plugin itself is free and everything in it is fully functional; nothing is locked or trial-limited. It connects to the GA Connector service, which is a paid subscription with a 30-day free trial (no credit card required). You need an account and API key for the plugin to do anything, because the attribution processing, CRM enrichment, and reporting happen in the service.

= How much does GA Connector cost? =

Plans are based on your monthly page views, with one price for your entire CRM account and no per-user fees. There's a 30-day free trial with no credit card required. See current plans at [gaconnector.com/pricing](https://gaconnector.com/pricing/).

= When does the plugin collect visitor data? =

Only once the tracking script runs in the visitor's browser. Nothing about the visitor is added to your pages when they're built. By default the script runs as soon as a page loads. To wait for consent, turn on **Consent banner and GTM** in the settings and load tracking through your consent banner or Google Tag Manager.

GA Connector cannot determine your legal obligations for you; you are the data controller for your own site, so review your setup with your privacy counsel. See the [Privacy Policy](https://gaconnector.com/about-us/privacy-policy) and the [GDPR guide](https://gaconnector.com/docs/gdpr-and-gaconnector/).

= Which CRMs and forms does it work with? =

Most CRMs and forms. See **Supported CRMs and forms** above, or [the full list](https://gaconnector.com/supported-software/).

= Where do I get an API key? =

From your [GA Connector dashboard](https://app.gaconnector.com/). It's in step 1 of the setup for your CRM, on the WordPress tab.

= Do I need a developer to set this up? =

No. Install the plugin and paste your API key. With smart tracking, you then connect your CRM in the GA Connector setup wizard. With cookie-based tracking, you add hidden fields to your forms, which most form builders let you do without code. If you get stuck, GA Connector's support team can help.

= How is this different from a plugin that just captures UTM parameters? =

UTM parameters only cover traffic you've tagged yourself. GA Connector uses UTMs as one signal among several: it also uses the referrer, IP data, and other lead-source information to determine a source for every visit, and it stores both first-click and last-click attribution along with device and location. That covers the organic, social, referral, and direct traffic that UTM-only capture misses.

= What data does the plugin send, and where? =

Visits go from the visitor's browser to your own site first, and your site passes them on to GA Connector. **External services** above lists what is sent and when. If you load tracking through your consent banner or Google Tag Manager, nothing is sent until the visitor accepts.

= Is my data safe? =

GA Connector stores data on EU-based Amazon Web Services servers, and calls between your site, the service, and your CRM use HTTPS. See the [Privacy Policy](https://gaconnector.com/about-us/privacy-policy) and the [GDPR guide](https://gaconnector.com/docs/gdpr-and-gaconnector/) for details on data handling.

= Does this work with a caching plugin? =

Yes. The plugin writes nothing per-visitor into the page, so it works with any caching setup, including full-page caching, whether that happens in a caching plugin, at your host, or at a CDN. The plugin also tells caching and optimization plugins to leave the tracker script and its inline settings block alone, so they are not delayed, deferred, combined, or minified.

= Will it work with Google Tag Manager or a consent banner? =

Yes, and this is recommended if you gate tracking on consent. Turn on **Consent banner and GTM** in the settings, and the plugin gives you a ready-made script tag to drop into Google Tag Manager or your consent banner. Your banner or GTM then decides exactly when tracking runs, so nothing fires before a visitor consents.

= Which tracking type should I choose? =

When you connect your API key, the plugin picks the one that suits your GA Connector account, and you can change it under **Tracking type**. **How it works** above explains the difference. Cookie-based tracking needs hidden fields in your forms; the settings page links to the setup guide.

= Where do I get support? =

For the fastest resolution, contact the GA Connector team directly through [gaconnector.com/contact-us](https://gaconnector.com/contact-us/) or by email at support@gaconnector.com. Support is included with every plan and covers everything end to end: this plugin, your account, tracking, and your CRM connection. You can also post plugin questions in the support forum here on WordPress.org.

== Screenshots ==

1. Attribution data in your CRM: a lead record showing the campaign, keyword, source, and first- and last-click details GA Connector filled in automatically.
2. Connected in one step: paste your API key, and the plugin confirms your account and recommends the right tracking type for your CRM.
3. The GA Connector setup wizard: copy your API key from the WordPress tab.
4. Cookie-based tracking for any CRM: when smart tracking doesn't work with your CRM, the plugin recommends cookie-based tracking instead.
5. Advanced settings: load tracking through your consent banner or Google Tag Manager, list your other domains, and turn on debug mode.
6. Revenue reporting in GA Connector: leads, opportunities, and closed-won revenue by channel, built from the data this plugin captures.

== Changelog ==

= 1.0.0 =
* First stable release. It has the same features as 0.10.0, and your tracking and settings stay as they are.

= 0.10.0 =
* New: cookie-based tracking, alongside smart tracking. Choose one or both under **Tracking type**.
* The plugin picks the tracking type that suits your GA Connector account when you first connect.
* The settings page shows the CRM on your GA Connector account, marks the recommended tracking type, and warns you if the type you pick won't work with your CRM.
* Redesigned settings page.
* The plugin now uses a web address unique to your site, so ad blockers can't block it everywhere at once. Its old addresses keep working.
* Sites updated from an earlier version keep smart tracking until you choose another type.

= 0.9.1 =
* Fixed: visitor locations on sites behind Cloudflare. The plugin now reads the visitor's real IP address, so locations are reported correctly.

= 0.7.0 – 0.9.0 =
* Removed the Enhanced tracking mode and its setting. Nothing about the visitor is added to your pages anymore; the tracking script reads it in the visitor's browser instead.
* Listing and maintenance updates: the plugin's icon, banners, and screenshots on WordPress.org.

= 0.6.0 =
* First public release.
* Tracking runs through your own domain, and your site passes each visit on to GA Connector.
* Works with any caching setup, because nothing about the visitor is added to your pages.
* Tracking can load on every page, or through your consent banner or Google Tag Manager.
* No cookies are set until the tracking script runs in the visitor's browser.
* Caching and optimization plugins are told to leave the tracking script alone.
* Works on multisite, with a separate API key for each site.

== Upgrade Notice ==

= 1.0.0 =
First stable release. Nothing changes in your tracking or settings.

= 0.10.0 =
Adds cookie-based tracking and a redesigned settings page. Your site keeps smart tracking until you choose another tracking type.

= 0.6.0 =
First public release.
