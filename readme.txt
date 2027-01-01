=== SitePulse - Performance Monitor and AI Diagnostics ===
Contributors: nilbug, frederickgzmn
Tags: performance, speed, optimization, monitoring, profiler
Requires at least: 5.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.5.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find and fix what slows your WordPress site. Real-time performance monitoring, plugin profiling, and external request tracking.

== Description ==

**SitePulse shows what slows your WordPress site and what to do about it.** Activate it, run the first check-up, and see which plugins, theme code and outside services use the most time.

* **Find slow plugins:** see the time that each plugin adds to a page load, for the last 24 hours.
* **Analyze any page:** enter the address of a product, a post or your shop and get clear findings.
* **See slow external requests:** find the outside services that make your visitors wait.
* **Catch PHP errors:** keep a log of recent errors and get an email after a fatal error.
* **Get PageSpeed and AI reports:** optional cloud features. They are on by default, and you can turn them off in the settings.
* **Check for known vulnerabilities:** compare WordPress, your active plugins and your theme with a public security database.
* **One dashboard:** a health score, a checklist to get started and tips in plain words. Technical details are under Plugin Activity.

These features are free. You do not need an account.

### 🚀 Features in Detail

**🚀Stop Guessing Why Your Site is Slow**
- 🚀 **AI Diagnostic** – Get an AI report on what slows your site down, with recommendations
- ⚡ **Performance Dashboard** – See load-time figures for the last 24 hours, and Core Web Vitals from your PageSpeed report
- 📊 **Health Score System** – Get one health score based on load time, plugin activity, external requests, memory usage, the number of plugins and errors
- 🔎 **Page Analysis** – Paste any address (a product, post, archive, your shop or search results) and see exactly which plugins, theme code and external requests slow that page down, with plain-English fixes. Start it from the toolbar on any page with "Analyze this page".

**🔍Identify Heavy Plugins Instantly**
- 🔍 **Slow Plugin Profiler** – Instantly detect which plugins are bottlenecks and how much time they consume
- 🎣 **WordPress Hook Analyzer** – See execution times for every hook to pinpoint slow callbacks
- ⏱️ **Detailed Timing Data** – Get millisecond-level timing information for debugging and optimization
- 🏆 **Performance Rankings** – Sort plugins and hooks by execution time to focus on what matters most

**API & External Service Monitoring**
- 🌐 **External Request Log** – Records slow external calls (payments, analytics, social media, etc.) with their response times
- ⚠️ **Slow API Detection** – See when third-party services are slowing down your site
- 📍 **URL & Response Code Tracking** – See exactly which endpoints are slow and their HTTP status codes

**Site Health & Stability**
- 🚨 **Automatic Fatal Error Detection** – Get an email at the address you set when a fatal error occurs, at most once an hour
- 📋 **Error Log** – Records PHP fatal errors (kept for two days) and warnings (kept for one hour), with automatic cleanup
- 🔄 **Works with Recovery Mode** – SitePulse leaves WordPress's critical error page and recovery email in place, so you can still get back into a broken site
- 💾 **Error Counts** – See how many fatal errors and warnings were logged recently

**Server & Resource Management**
- 💾 **Memory Usage Monitoring** – See how much memory each page load uses and which plugins use the most
- 🔧 **Pause Background Tasks** – Stop WP-Cron from starting on page loads, with one switch
- 📊 **Plugin Count Score** – A score that goes down as the number of active plugins grows

**Smart Features**
- 🎨 **One guided dashboard** – A health score, a getting-started checklist and plain-English tips, in light or dark, with hook-level detail under Plugin Activity
- 🧠 **AI-Powered Diagnostics** – Get AI recommendations for performance optimization
- 🎯 **Google PageSpeed Integration** – Built-in PageSpeed Insights reports with actionable recommendations
- 📧 **Email Alerts** – One email address for fatal error alerts
- ✅ **Smart Onboarding** – A two-step setup that ends with a real check-up of your homepage

**Developer-Friendly**
- 👨‍💻 **Advanced Profiler Data** – Hook-level metrics and detailed execution analysis for developers
- 🔐 **Privacy You Control** – Monitoring runs on your site. Cloud features are on by default, and you can turn them off at any time
- 📱 **Admin Bar Widget** – Quick access to performance metrics from anywhere in WordPress

**Customization & Control**
- 🎚️ **Toggle Features On/Off** – Enable or disable monitoring features as needed
- ⏸️ **Pause Monitoring** – Stop measuring page loads from the toolbar without deactivating; settings and history are kept
- 🔐 **Cloud Services Are Optional** – Turn off PageSpeed, AI reports and the other cloud features at any time; local monitoring keeps working
- 🛡️ **Email Blocking** – Block outgoing emails during testing or prevent email spam

**Security**
- 🛡️ **Vulnerability Scanner** – Scan your site for known vulnerabilities and get recommendations for fixing them

### 💎 Core Features are Free Forever
We believe every site owner deserves a fast website. The **Performance Monitoring**, **Plugin Profiler**, **Error Tracking** and all the current features included in this version are **Free Forever**. We will never paywall these essential tools.

### 🚀 SitePulse Pro: every site in one dashboard
SitePulse Pro is the paid dashboard at sitepulse.me. It works with this free plugin, so there's nothing extra to install: get a connection key under SitePulse Settings → Remote Management, then add the site to your dashboard.

* **All your sites on one screen:** plugins, themes, available updates and health for every connected site.
* **Safe updates:** a backup first, then one update at a time, each checked on key pages and rolled back when it breaks them.
* **Backups:** schedules and recent backups from UpdraftPlus or BackWPup, with warnings for missing or overdue ones.
* **One timeline per site:** updates, page speed and PHP fatal errors in one history.
* **Visual monitoring:** screenshots of your monitored pages, compared before and after a safe update.
* **Client reports and alerts:** monthly reports, alerts in Slack and summaries by email.

Every plan starts with a 14-day trial. A card or PayPal is required, and you get a reminder before the first payment.

👉 **[Start a SitePulse Pro trial](https://sitepulse.me/pricing/?utm_source=wordpress.org&utm_medium=readme&utm_campaign=pro-trial)**

---

== External Services & Data Privacy ==

**SitePulse** measures your site locally. It also uses an external service, **api.sitepulse.me**, for its cloud features. These are controlled by one setting, **Cloud Services**. **Cloud Services is on by default**, and you can turn it off at any time under SitePulse → Settings. Local monitoring keeps working without it.

### 🔗 External Service Integration
SitePulse communicates with **api.sitepulse.me** (operated by the plugin developer) to provide:
- **PageSpeed Reports** – Google PageSpeed Insights analysis with performance scores, Core Web Vitals metrics, and page screenshots
- **AI Diagnostic Reports** – AI-powered performance analysis and optimization recommendations
- **Vulnerability Checks** – a comparison of WordPress, your active plugins and your theme with a database of known vulnerabilities
- **Remote Management (optional)** – lets your SitePulse dashboard show this site's backups (UpdraftPlus or BackWPup) and its plugin, theme and WordPress updates, and start, cancel or set up its backups. It stays off until you turn it on for the site in your SitePulse dashboard, and you can block it in SitePulse's settings.

### 📊 What Data is Sent?
While Cloud Services is on, SitePulse sends **technical data about the site** to api.sitepulse.me:
- The site address and the site name
- The IP address of the server that hosts the site
- The WordPress version, the active theme, and the names, versions and slugs of the active plugins
- The time and memory that plugins and WordPress hooks used in the last 24 hours
- Slow external requests: their full addresses and response times
- Whether WP-Cron is late, and the number of errors in SitePulse's error log
- The site's SitePulse license key, which identifies the site

### 🔒 What Data is NOT Sent?
SitePulse **does NOT send**:
- ❌ Personal data of your users, customers or visitors (names, email addresses, passwords, visitors' IP addresses)
- ❌ Content (posts, pages, comments, orders, custom data)
- ❌ Database content, backup files or storage logins

The server's own IP address is sent, as listed above. Please note: the text of an error message comes from the plugin or theme that caused the error. In rare cases, a plugin can write personal data in its own error message.

### 🪪 Registering the Site
The first time Cloud Services run, the site registers with api.sitepulse.me and receives a license key. When the site registers without a key, with a key that api.sitepulse.me does not know for the site's address, or after api.sitepulse.me refused the key that signs the site's remote management requests (a new install, a reinstalled plugin, a restored or copied database, or a site that used the discontinued SitePulse Pro plugin), api.sitepulse.me opens the site's home address with `?sitepulse_registration_proof=1` to check that the request came from the site. The site answers with a one-time code for that registration alone, and with nothing else. The check needs a home page that the internet can open over HTTPS.

### 🔁 Remote Management
While Cloud Services are on, the site checks in with api.sitepulse.me every hour, and every 5 minutes while remote management is on. A check-in sends the SitePulse and WordPress versions, which backup plugin is active, whether remote management is blocked on the site, how WP-Cron runs there: the address of wp-cron.php, whether WP-Cron is turned off and how long scheduled tasks have been waiting, and whether the site's own server can reach its wp-admin, as the plugin's hourly check found it: the HTTP status of wp-admin and the login page, how long they took, when it checked and, when they failed, why (a timeout, a connection error, an HTTP status or a PHP fatal error, with the first line of the error message, up to 200 characters).

Only while remote management is on, the site also sends:
- Plugin and theme names, versions, whether they are active, their auto-update setting and available updates
- WordPress, PHP and database versions, the site language and time zone, and the free disk space
- The names of other site management tools that are active on the site
- Backup schedules, how many backups are kept, storage types, the result of the last backup and the dates and sizes of recent backups
- Events when plugins, themes, translations or WordPress are updated, a plugin is activated or deactivated, the theme changes or a backup finishes
- Page speed figures from SitePulse's profiler: once a day, the time plugins, themes and WordPress took per page load the day before (with the five slowest), and after each update, the updated item's time on the full day before and the full day after it
- PHP fatal errors in SitePulse's error log: the first line of the message (up to 300 characters), the file and the line
- How far a running update or undo is: its step, the backup's progress and the item it is on

While remote management is on, the dashboard can also:
- Start or cancel a backup, and apply backup settings saved in your dashboard (schedules, how many backups to keep, which parts of the site to include) to UpdraftPlus or BackWPup. It restores a backup only when you undo a safe update from the dashboard (see below), and never deletes backups or changes where they are stored.
- Update plugins, themes and WordPress, on request or automatically under the site's update policy (by default security and minor updates, three days after release, between 1 and 5 am site time). Updates run through WordPress's own updater, so they come from WordPress.org or a premium plugin's own updater, never from api.sitepulse.me. Each update is preceded by a backup and followed by a check of the home page, wp-admin and, with WooCommerce, the cart and checkout; a plugin or theme that breaks them is rolled back to its previous version.
- Run a safe update of one plugin or theme. First the plugins (or themes) folder and the database are backed up with UpdraftPlus or BackWPup; without a backup plugin there is no backup. SitePulse's screenshot service loads the site's monitored public pages (the home page by default) just before and just after the update and compares them. If a page changed a lot or stopped loading, the dashboard offers to keep the update or undo it. With an UpdraftPlus backup, undoing restores that folder and the whole database to the time of the backup, so anything saved since (such as orders, comments or form entries) is lost; otherwise it reinstalls the previous version from WordPress.org. After an undo, WordPress's own automatic updates do not install the undone version again, for 90 days or until a newer version is installed.
- Turn WordPress's own automatic updates on or off for plugins and themes.

Remote management runs in WP-Cron, which WordPress only runs when the site gets visitors unless a server cron job runs it. So while remote management is on, api.sitepulse.me requests the site's wp-cron.php, at most once a minute, when the dashboard has work waiting for the site or the site has stopped checking in. That request sends no data; with `?sitepulse_check_in=1` the site checks in during that run instead of at its next scheduled check-in.

Requests are signed with the site's SitePulse license, or with a key the dashboard rotates for remote management; a remote management request never contains the license key itself. Remote management never sends backup files, passwords, storage credentials or site content, and SitePulse never installs code from api.sitepulse.me. Turn on "Block remote management" in SitePulse's settings to stop it on this site at any time, whatever the dashboard says.

### 💬 Feedback When You Deactivate
When you deactivate SitePulse, a window asks why. Only if you send an answer, it goes to api.sitepulse.me with the site address, your reason, comment and rating, and the SitePulse and WordPress versions. "Skip" sends nothing.

### ⏰ Data Transmission Schedule
- Every 6 hours: the site report (the list under "What Data is Sent?")
- Every hour: the check-in described under "Remote Management"
- When you ask for an AI report: the data the report needs, with the known vulnerabilities and up to 20 slow external requests
- When vulnerabilities are checked: the names and versions of WordPress, the active plugins and the theme
- Nothing is sent while Cloud Services is off

### 🔐 Your Control & Privacy
- The data is used to show results, find known security problems, make reports and send the alerts you choose
- You can turn Cloud Services off at any time from the plugin settings
- The plugin continues to work locally without external features
- No data is sold

**Service Terms**: By using SitePulse's cloud features, you acknowledge that the technical data above is sent to api.sitepulse.me for analysis.
**Privacy**: For more information, visit: https://sitepulse.me/privacy/

---

== Installation ==
### Try it in WordPress Playground (No Installation Required)
You can instantly try SitePulse without installing anything using WordPress Playground:

[Try SitePulse Demo](https://playground.wordpress.net/?plugin=sitepulse&login=yes&url=/wp-admin/admin.php?page=wpsp_sitepulse)

This opens a temporary WordPress environment in your browser with SitePulse pre-installed and activated.

### Standard Installation
1. Upload the `sitepulse` folder to `/wp-content/plugins/`
2. Activate **SitePulse** from the Plugins screen.
3. Open the **SitePulse → Dashboard** menu to view metrics and configure options.
4. (Optional) Set up scheduled checks using WP-Cron or your hosting panel’s cron jobs.

---

== Frequently Asked Questions ==

= Can I try SitePulse without installing it? =
Yes! You can instantly try SitePulse using WordPress Playground — a browser-based WordPress environment. Click [Try SitePulse Demo](https://playground.wordpress.net/?plugin=sitepulse&login=yes&url=/wp-admin/admin.php?page=wpsp_sitepulse) to launch a temporary WordPress site with SitePulse pre-installed. No account or installation required.

= Does SitePulse slow my site down? =
SitePulse adds a small amount of work, because it measures each page that WordPress builds. Each tracker is optional and can be switched off at any time, and you can pause all of them from the SitePulse toolbar menu ("Pause monitoring") without deactivating the plugin, and compare for yourself.

= How do I find out why one specific page is slow? =
Open the page on your site and choose **SitePulse → Analyze this page** in the toolbar, or go to **SitePulse → Page Analysis** and paste its address. SitePulse loads the page a few times as a logged-out visitor and shows how long WordPress needs to build it, how much of that time each plugin and your theme take, every external request the page makes, and what to do about it. It works for any front-end address: products, posts, pages, archives, your shop and search results.

= Page Analysis says my server could not load the page. What now? =
Some hosts, firewalls and password-protected staging sites block a site from requesting its own pages. Click **Open the page and measure my visit**: the page opens in a new tab, SitePulse measures that visit, and the report appears in the first tab. The same happens if a page cache or CDN answers instead of WordPress.

= What time period do the warnings and rankings cover? =
The last 24 hours. Speed warnings, Plugin Activity, scores and AI diagnostics are based on the time each plugin's and theme's own code adds to a page load during the last 24 hours. A plugin you fixed, updated or deactivated stops being flagged within a day, and code that runs very often but quickly is not flagged however much its time adds up. Activity of code that has not run for two days is removed. The External Requests screen keeps its full log.

= Can I pause SitePulse instead of deactivating it? =
Yes. Choose **Pause monitoring** in the SitePulse toolbar menu (or "Pause instead of deactivating" when you deactivate). SitePulse stops measuring page loads, so it adds no profiling overhead, and keeps your settings and history. Choose **Resume monitoring** when you need it again.

= Does SitePulse use external services? =
Yes. SitePulse uses api.sitepulse.me for PageSpeed reports, AI diagnostics, vulnerability checks and remote management. One setting, Cloud Services, controls them. It is on by default, and you can turn it off at any time. Local monitoring works without any external connection.

= What data does SitePulse send? =
When Cloud Services is on, the plugin sends technical data to api.sitepulse.me: the site address and name, the server's IP address, WordPress, theme and plugin versions, speed data, slow external requests and error counts. It does not send visitor data, content or passwords. The setting is on by default, and you can turn it off at any time.

= Can I see my backups and updates in the SitePulse dashboard? =
Yes, with UpdraftPlus 1.26 or later or BackWPup 5 active. Turn remote management on for the site in your SitePulse dashboard to see its backup schedules, recent backups, plugins, themes and available updates, start or cancel a backup, apply backup settings you saved in the dashboard, and update plugins, themes and WordPress safely: after a backup, one at a time, with a rollback when an update breaks the site. You can block it from SitePulse's settings at any time. It is not available on multisite networks yet.

The check after each update loads wp-admin from the site's own server, so SitePulse checks every hour that it can, and shows the result under Site Information and in the toolbar, with a Check now button. When it cannot (often a host that blocks a server's requests to itself, or a PHP fatal error), your SitePulse dashboard shows it too, since updates would stop until it is fixed.

= Can it work with WooCommerce or multisite? =
Yes. Page Analysis works on any front-end address, including WooCommerce product, shop, cart and category pages. SitePulse also runs on a multisite network, but a site of a network cannot connect to the SitePulse dashboard yet.

= Is this a "Lite" version with limited features? =
No. This is the Core version of SitePulse, a fully functional, unlimited performance monitor, and the features you see here will stay free forever. SitePulse Pro is the paid dashboard for managing many sites from one place.

= I use the SitePulse Pro plugin. What happens to it? =
The SitePulse Pro plugin is discontinued: SitePulse Pro is now the dashboard at sitepulse.me, and it works with this plugin. Deactivate and delete SitePulse Pro and activate SitePulse. SitePulse registers the site again by itself with its next site report, within six hours. After that, choose Get connection key under SitePulse Settings → Remote Management and add the site to your dashboard.

= How do I start a SitePulse Pro trial? =
Start a 14-day trial at [sitepulse.me](https://sitepulse.me/pricing/?utm_source=wordpress.org&utm_medium=readme&utm_campaign=pro-trial), then choose Get connection key under SitePulse Settings → Remote Management and add the site to your dashboard. Every plan asks for a card or PayPal to start its trial.

---

== Screenshots ==
1. Real-time Admin Dashboard – View load-time metrics, Core Web Vitals, and Google PageSpeed Insights reports at a glance
2. Performance Overview – Easily spot what's slowing your site down with a beginner-friendly dashboard view
3. Settings & Controls – Customize monitoring features, manage error logs, and toggle services on/off for testing and optimization
4. Page Analysis – See exactly which plugins, theme code and external requests slow down any page, with plain-English findings
5. Interactive Setup Wizard – A short guided setup to configure monitoring preferences and get started
6. Setup Wizard – Choose what SitePulse tracks; you can pause either tracker later.
7. Plugin Activity – Hook-level metrics and detailed execution analysis for power users
8. Onboarding ends with a real check-up of your homepage and clear next steps.
9. Analyze this page – Start a Page Analysis of any product, post or archive from the toolbar, or pause monitoring without deactivating.
10. Actionable Performance Recommendations – Receive tailored optimization suggestions to quickly identify and resolve bottlenecks

---

== Changelog ==
= 1.5.4 =
* New: query logging (SAVEQUERIES) can be turned off again on the Dashboard, in the Database & Speed Checks card that turns it on. When SAVEQUERIES is set somewhere SitePulse cannot change (by your host, by another plugin, or by a line of wp-config.php written in another way), SitePulse now says so and leaves wp-config.php alone, instead of adding a second line.
* Fixed: SitePulse sent no email for a fatal error that happened while WordPress was loading the plugins, which is what a broken plugin update usually causes. The email now goes to your Emergency Contact Email when the request has ended, at most once an hour as before. Pause Outgoing Emails still stops it, and WordPress's own critical error page and recovery email are not changed.
* Fixed: External Requests logged a request as slow from half a second on. It now logs it from the limit itself: 1 second, or the value of WPSLOWHTTP_THRESHOLD. Requests between half a second and one second that are already in the log stay there until newer ones replace them; warnings stop naming them within a day.
* Changed: the plugin's texts say what SitePulse does today. The message for remote management names Cloud Services, the setting's only name. The empty PageSpeed cards say that the first speed test can take some hours and that SitePulse then tests about once a month, not every 24 hours. The setup wizard says what the cloud switch sends. The SitePulse Pro banner and this readme no longer offer a Founders trial without a card: every plan asks for a card or PayPal.
* Changed: this readme describes only what the plugin does today, and lists all the data that Cloud Services send, including the server's IP address and the site name.

= 1.5.3 =
* New: your SitePulse dashboard can install and activate a backup plugin, UpdraftPlus or BackWPup, on a connected site that has none. The plugin comes from WordPress.org through WordPress's own installer. SitePulse checks the site's pages before and after, and deactivates the plugin again when a page breaks. A copy that is installed but inactive is only activated, and an outdated copy is refused. A site that blocks remote management is left alone.
* Changed: SitePulse now has one dashboard. The Advanced view (the classic dashboard) is retired: every SitePulse screen opens in the dashboard that was called the Simple view, and the switch between the two is gone. Hook timings are under Plugin Activity, outgoing requests under External Requests, and slow queries and autoloaded options on the Dashboard. If you had chosen the Advanced view, the dashboard tells you so once. Collected data is not changed.
* Changed: the setup wizard has two steps, tracking and the first check-up, because there is no dashboard left to choose.
* Fixed: on the Settings screen, Email Blocking offered two modes that do not exist, so the mode could only be changed in the Advanced view. It now offers the three real modes and shows the one in use.
* Fixed: the Settings screen showed "Background Task Issue Found" on every site. It now shows it only while WP-Cron is late, and says for how long.
* Fixed: the Dashboard did not say why an AI diagnosis failed, or that a vulnerability scan was waiting in the queue. Only the Advanced view did.
* Fixed: Email Blocking and Pause Background Tasks did nothing. The switches were saved and shown as on, but never applied, and Email Blocking relied on a filter WordPress ignores. They work now: with Email Blocking on, WordPress sends no email, and with background tasks paused, page loads no longer start WP-Cron (a server cron job that requests wp-cron.php still runs the tasks). If one of them was switched on, this update switches it off, because your site has been sending email and running its tasks all along, and the dashboard tells you so. Switch it on again under Settings if you want it.
* Improved: Plugin Activity lists every callback of the last 24 hours (the first 50, then Show all) instead of stopping at 50. External Requests shows the file that made each request and when. Site Info shows the company, logo and date of your custom branding.
* Improved: after you skip the setup wizard, the dashboard reminds you of it until you dismiss the reminder. The reminder had stopped appearing on SitePulse screens.
* Fixed: SitePulse refused a site when its license key did not match SitePulse's record for the site's address (a copied or restored database, a cloned site, or a plugin installed again without its key). The site could not send reports or connect to the dashboard. Now the site proves that the request comes from its own address, and SitePulse registers it again by itself with the next site report.
* Fixed: a site that used the discontinued SitePulse Pro plugin registers again in the same way.
* Fixed: a site with the right license could stay refused for good when it no longer had the remote management key that the dashboard had replaced (a database restored from an older backup, a plugin deleted and installed again, a copy of another site). The site now proves itself with its next site report, at once when a check-in is refused for the first time, and remote management works again.
* Changed: when "Get connection key" or "Check connection" is refused because of the license or the key, the site registers again at once and tries one more time. If that fails, the connection box says what SitePulse needs.
* Changed: the messages about SitePulse Pro now say that the SitePulse Pro plugin is discontinued and that SitePulse Pro is the dashboard at sitepulse.me.
* Fixed: SitePulse no longer interferes with the recovery email WordPress sends after a fatal error, which carries the link to recovery mode.
* Fixed: the SitePulse Pro banner is no longer shown on a white-labelled site, on a site the dashboard already manages, or on a multisite network.
* Fixed: when code throws an error during a remote update, the site leaves maintenance mode and goes back to the previous version at once.
* Fixed: on a multisite network, uninstalling SitePulse removed its data from the main site only. It now removes it from every site of the network (a network of more than 10,000 sites keeps the old behavior).
* Fixed: on a multisite network, the connection box asked to turn on Cloud Services, which were on. It now says that a site of a network cannot connect to a SitePulse dashboard yet.

= 1.5.2 =
* Fixed: a fatal error on the site shows WordPress's "There has been a critical error on this website" page again, and recovery mode can start. With SitePulse active, visitors got a blank page instead.
* Changed: the dashboard banner and the readme now point to SitePulse Pro, the paid dashboard, and its 14-day trial instead of an early-access waitlist.

= 1.5.1 =
* Fixed: with the hook profiler on and BackWPup active, every wp-admin page died with Class "WP_List_Table" not found.
* Additional fixes to the remote management.

= 1.5.0 =
* New: Remote management (optional). Your SitePulse dashboard can show this site's plugins, themes and available updates, plus a history of updates, plugin changes and backups, and update plugins, themes and WordPress, on request (on one site, or on all your sites at once) or under an update policy (by default security and minor updates, after three days, at night): a backup first when UpdraftPlus 1.26+ or BackWPup 5 is active, then one update at a time through WordPress's own updater, each checked on the home page, wp-admin and WooCommerce's cart and checkout, and rolled back when it breaks them. With UpdraftPlus 1.26+ or BackWPup 5 active, the dashboard also shows this site's backup schedules and recent backups, can start or cancel a backup and apply saved backup settings (schedules, how many backups to keep, what to include), and warns about backups kept only on the server, missing or overdue backups and unusually small ones. The dashboard also shows how each update changed page speed (the full day before against the full day after), daily page speed and PHP fatal errors in one timeline of everything that changed on the site, builds monthly client reports, and can alert you by email, Slack or webhook when an update or backup fails, check-ins stop or the site slows down. It is off until you set the site up in your dashboard with its connection key, and you can block it at any time under SitePulse Settings. An update cut short by a PHP time limit or crash takes the site out of maintenance mode and puts the previous version back, and the dashboard can rotate the key remote management signs with.
* New: safe update of one plugin or theme from your dashboard: the plugins (or themes) folder and the database are backed up first, screenshots of the site's monitored pages taken just before and after the update are compared, and when a page changed a lot or stopped loading you can keep the update or undo it. Undoing restores the folder and the whole database from the UpdraftPlus backup (anything saved since is lost), or without one reinstalls the previous version from WordPress.org.
* New: connect this site to your SitePulse dashboard with a connection key, as with ManageWP: choose Get connection key under SitePulse Settings → Remote Management (or the Connection key link on the Plugins screen), then enter the site's address and the key in your dashboard. A site with the free plugin joins one of your plans, and it is set up at once: it registers with SitePulse if needed, checks in as soon as the key is used, even when its WP-Cron does not run, and the settings page updates by itself. You can disconnect it from the settings at any time.
* New: SitePulse checks every hour, from the site's own server, that wp-admin and the login page load, the way WordPress checks an edited plugin for errors. Site Information (System Information in the Advanced dashboard's settings) and the toolbar show whether wp-admin can be reached, why not when it cannot (a timeout, a blocked connection, an HTTP error or a PHP fatal error) and since when, with a Check now button, and each check-in tells your SitePulse dashboard, which warns that updates would stop.
* New: remote management also works on sites where WP-Cron does not run by itself (few visitors, or DISABLE_WP_CRON without a server cron job): api.sitepulse.me wakes the site's WP-Cron when the dashboard has work for it, so updates and backups start within about a minute, and the dashboard warns when a site's WP-Cron is not running, with the server cron job to add. When a check-in is 10 minutes late, an administrator's wp-admin page checks in after it loads.
* Fixed: with SitePulse active, WordPress's plugin and theme editors missed most PHP fatal errors in edited code (those PHP reports as uncaught exceptions, such as a call to a missing function), because SitePulse's error log caught them first. WordPress now sees them again; SitePulse still logs each one.
* Fixed: an AI diagnosis on a site without a license key (for example, after its key was removed) failed with "the license key field is required". The site now registers with SitePulse first and gets a key; when SitePulse refuses, the message says why.
* Fixed: the vulnerability scan said "Vulnerabilities detected." on a site with none, answered "Free scan requests exhausted" to any refused request, and showed nothing in Easy Mode while the first scan waited in the queue. It now says when the queued scan was requested and when to check again, counts the findings, and explains a refusal (daily limit, Pro license, SitePulse temporarily unavailable).
* Fixed: Easy Mode said "No Threats Found" before the first vulnerability scan, and showed the severity of every finding as "Unknown".
* Fixed: a failed AI diagnosis kept showing "Waiting in queue" and could start a new diagnosis by itself an hour later. It now shows the failure, the reason SitePulse gave and a retry button. A temporary server error no longer marks a diagnosis as failed or hides the previous report.

= 1.4.7 =
* Fixed: after SitePulse had been running for a while, warnings kept blaming plugins that were slow in the past or that simply ran often. Warnings, rankings, scores and AI diagnostics now use the last 24 hours and the time each plugin's own code adds to a page load.
* Fixed: slow external requests from earlier days no longer appear as warnings or in diagnoses; the External Requests log still lists them.
* Fixed: "Slowest Plugins" lists plugins slowest first, with averages over the last 24 hours.
* Fixed: the dashboard assistant showed "?ms" for the slowest item and based its heaviest-plugin tip on outdated timings.
* Improved: Plugin Activity forgets code that has not run for two days, so stored data stays small.

= 1.4.6 =
* New: Page Analysis. Analyze any page (products, posts, archives, your shop, search results) and see which plugins, theme code and external requests slow it down, with plain-English findings. Replaces the old single-page tracking, which only supported posts and pages and mixed in data from other requests.
* New: "Analyze this page" in the toolbar on every front-end page.
* New: when the server cannot load its own pages, Page Analysis measures your browser visit instead.
* New: Pause and resume monitoring from the toolbar, without deactivating.
* New: getting-started checklist on the dashboard.
* Improved: the Simple dashboard (Easy Mode) is now the default; the classic dashboard is the "Advanced view". Dashboard preferences are saved per user instead of per browser.
* Improved: onboarding ends with a real check-up of your homepage.
* Improved: plain menu names: Page Analysis, Plugin Activity and External Requests.
* Improved: profiler measures each callback's own time, so nested plugins are no longer counted twice.
* Improved: pages for visitors no longer load jQuery or SitePulse styles; only administrators who see the toolbar do.
* Improved: the deactivation dialog offers to pause instead, a quick-start guide and a support link, and can be translated.
* Improved: uninstalling also removes the error log and plugin timing data.
* Fixed: switching off External Requests tracking now really stops it (it kept recording before), and the dashboard switches confirm the right state.
* Fixed: single-file plugins (such as Hello Dolly) appear under their own name in Plugin Activity.
* Fixed: a deprecation notice from the error handler on PHP 8.4 and newer.
* Fixed: PHP warnings and errors (such as "Undefined array key avg_ms") when a site still holds data saved by earlier versions or damaged data.
* Removed: the simulated "Real-Time Tracking" modal on the front end.

= 1.4.5 =
* Better reporting
* Cron Fixes

= 1.4.4 =
* Fixed an UI bug
* Improved performance for plugins with hooks

= 1.4.3 =
* Hooks now display the url of the page that triggered it
* Remove sitepulse pro dependencies
* Added early profiler
* Auto increment profiler calls when persistent
* Auto detect active hooks activately consuming resources
* Fixed a bug where the hook report was not showing


= 1.4.2 =
* Hook and api hook bugs fixed


= 1.4.1 =
* Better performance handling
* sitepulse alternative cronjobs management
* Fixes

= 1.4.0 =
* Easy Mode for beginners
* AI Assistant integration
* Fixes

= 1.3.6 =
* Streamlined onboarding wizard from 7 steps to 3 steps for faster setup
* Added performance impact indicators (High Impact, Average, Good) for plugin activity
* Added internal request identification in External Requests reports
* Admin bar compact view mode option for cleaner interface
* Clarified feature naming: "Performance Monitor" and "External Requests tracker"
* Enhanced settings page with email blocking and WP Cron configuration warnings
* Improved deactivation feedback modal

= 1.3.5 =
* Autoload option
* Error report free version
* Cron fails detection
* Feedback from deactivation - Help us to improve

= 1.3.0 =
* Whitelabel support
* AI Diagnostic is here!

= 1.2.8 =
* vulnerabilities scan + fix and improvements

= 1.2.2 =
* Hotfix and cleanup

= 1.2.0 =
* Complete UI redesign with modern, intuitive dashboard interface
* Enhanced plugin load time detection and performance metrics
* Refreshed frontend and backend iconography for better visual clarity
* Improved API request tracking and cron job management
* Comprehensive error handling with fatal error email notifications
* New Basic View for simplified performance overview
* Code optimization and performance improvements
* Added PageSpeed Insights widget integration
* Fixed recovery mode email notifications
* Introduced performance glossary for user education
* Refined button styling with design system guidelines
* Google PageSpeed Insights branding and integration
* Confirmed compatibility with WordPress 6.9

= 1.1.1 =
* Added admin notices to surface important updates and status messages
* Automatically enable Tracker mode when the plugin is activated
* Confirmed compatibility with WordPress 6.8

= 1.1.0 =
* Added frontend tracking interface
* Block cronjobs and outgoing emails
* Load time tracking per page and plugin usage report

= 1.0.0 =
* Initial public release with uptime monitoring, dashboard, and basic profiler

---

== Upgrade Notice ==
= 1.5.3 =
The Advanced view (the classic dashboard) is retired: SitePulse opens in its one dashboard for everyone. Email Blocking and Pause Background Tasks, which did nothing before, now work: if one was switched on, the update switches it off and says so, so your site keeps sending email and running its tasks.

= 1.5.0 =
Adds optional remote management from your SitePulse dashboard: updates, backups, connection keys and safe updates with visual checks and one-click undo. Nothing changes on this site until you connect it with its key. Warnings and rankings now use the last 24 hours.

= 1.1.1 =
Adds admin notices to surface important updates and status messages, automatically enables Tracker mode on activation so performance tracking starts immediately, and confirms compatibility with WordPress 6.8.

---

== Support ==
Having trouble or have suggestions?  
→ Visit the [SitePulse Support Forum](https://wordpress.org/support/plugin/sitepulse/) or open an issue on GitHub.  
We respond quickly and love feedback that helps improve performance visibility for everyone.
