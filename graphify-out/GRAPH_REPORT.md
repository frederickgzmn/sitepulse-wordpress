# Graph Report - plugin-merged  (2026-12-30)

## Corpus Check
- 197 files · ~286,084 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 20 file(s) not represented in the graph (top: .css 8, .map 7, (none) 3)

## Summary
- 5469 nodes · 13860 edges · 264 communities (116 shown, 148 thin omitted)
- Extraction: 81% EXTRACTED · 19% INFERRED · 0% AMBIGUOUS · INFERRED: 2608 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `10cb8a12`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- bootstrap.esm.js
- bootstrap.bundle.min.js
- bootstrap.esm.min.js
- Tooltip
- Nt
- current_time
- bootstrap.js
- ._queueCallback
- Tooltip
- TemplateFactory
- Carousel
- Sitepulse_Onboarding
- St
- TemplateFactory
- TemplateFactory
- Fi
- bootstrap.bundle.js
- Tooltip
- backend.js
- Fs
- TemplateFactory
- Collapse
- .fetch
- Sitepulse_Page_Analysis
- SitePulse
- Tooltip
- Sitepulse_Remote_Backups
- Toast
- Swipe
- Qi
- Carousel
- Collapse
- Carousel
- RemoteUpdatesTest.php
- Carousel
- Backdrop
- RemoteBackupCommandsTest
- getWindow
- RemoteRecoveryTest
- Backdrop
- Offcanvas
- bootstrap.min.js
- be
- Offcanvas
- R
- Offcanvas
- Sitepulse_Frontend
- RemoteUpdatesTest
- .response
- Tab
- Sitepulse_Plugin
- remove
- CoreAdditionalBehaviorTest
- delete_option
- BaseComponent
- Zs
- Dropdown
- Dropdown
- Dropdown
- Tab
- Tab
- Sitepulse_Getting_Started
- RemoteApiMockTest
- Tab
- onboarding.js
- RemoteClientTest
- apply_filters
- blueprint.json
- TemplateRenderingTest
- BaseComponent
- .time
- Dropdown
- remove
- BaseComponent
- with
- ScrollSpy
- Modal
- Sitepulse_Remote_Inventory
- ScrollSpy
- ScrollSpy
- easy-mode.js
- PageAnalysisTest
- plugin_basename
- Ss
- ScrollSpy
- current_user_can
- .theme
- ts
- RestApiTest
- Sitepulse_Remote_Events
- RestCoverageTest
- Qn
- ScrollBarHelper
- RemoteBackupsTest
- Backdrop
- ErrorHandlerVariantsTest
- Zi
- Ce
- Es
- PluginTest
- .check_in
- Sitepulse_Remote_Recovery
- sitepulse_global.js
- Repository Guidelines
- SitePulse Logo
- WordPress Pulse Logo
- CommandCode
- page-analysis.js
- SitePulse WordPress Plugin Icon
- SitePulse Logo
- Sitepulse Plugin Icon
- Sitepulse Logo
- update_option
- do_action
- Sitepulse_Settings
- appserver
- home_url
- VersionBumpTest
- PageAnalysisTest.php
- Sitepulse_CurLoader
- Sitepulse_Test_Backups
- SitePulse — See What's Powering (or Slowing) Your Site
- RemoteConnectionTest
- StoredDataRobustnessTest
- Key Features
- Privacy First
- composer.json
- SitePulse Pro
- taste.md
- AdminAccessTest
- PresentationWordPress.php
- RemoteInstallTest.php
- onboarding.test.cjs
- Sitepulse_Remote_Activity
- BackendTest
- ps
- Modal
- Sitepulse_Backend
- Architecture
- browser
- backend.test.cjs
- Ln
- LifecycleTest
- oi
- WP_REST_Request
- Sitepulse_Remote_Management
- coverage.cjs
- browser.cjs
- get_transient
- .reset
- contains
- DiagnosticTemplateCoverageTest
- remaining-browser-behavior.test.cjs
- js-coverage.cjs
- get_option
- Me
- Deprecating code
- RemoteBackupsTest.php
- RemoteInstallTest
- Offcanvas
- AI Diagnostics
- WordPress.php
- Sitepulse_Page_Tracker
- .store_whitelabel_data
- Sitepulse_Plugin
- OptionalViewIntegrationTest
- package.json
- mo
- .setUp
- Sitepulse_Remote_Install
- page-analysis.test.cjs
- Sitepulse_SSL_Health
- pro-loader-boundary.php
- R
- Sitepulse_Test_Filesystem
- remote-connection.js
- Dashboard (portal) endpoints
- StoredDataRobustnessTest.php
- B
- add_filter
- Installation
- RecentDashboardTest
- RemoteInventoryTest
- sitepulse_test_site_pages
- CoreVariantsTest
- Sitepulse_Plugin_Profiler
- ApiVariantsTest
- RemoteVariantsTest
- .setUp
- WP_REST_Response
- Sitepulse_Test_Admin_Only_Callback
- Sitepulse_Test_Local_Filesystem
- Toast
- Sitepulse_CurLoader
- RemoteManagement.php
- lt
- sitepulse_test_subprocess
- .backwpup_configure
- BaseComponent
- Collapse
- qt
- TemplateTest
- pi
- Collapse
- Qt
- wp_next_scheduled
- build-zip.sh
- Backdrop
- admin-access.js
- Sitepulse_Test_Profiler_Callback
- Sitepulse_Cron_Fallback
- Swipe
- CronCoverageTest
- profiler.php
- RecentActivityTest
- ApiServiceTest.php
- get_bloginfo
- ProfilerTest.php
- an
- RemoteConnectionTest.php
- scripts
- Sitepulse_Test_Case
- Ie
- Backdrop
- vs
- un
- RemoteBackupCommandsTest.php
- Wi
- delete_transient
- EasyModeSaveQueriesTest
- Sitepulse_Test_Options_Table
- CronTest.php

## God Nodes (most connected - your core abstractions)
1. `update_option()` - 349 edges
2. `get_option()` - 263 edges
3. `Sitepulse_Test_WP` - 86 edges
4. `RemoteUpdatesTest` - 77 edges
5. `RemoteRecoveryTest` - 73 edges
6. `Sitepulse_Test_Case` - 73 edges
7. `WP_Error` - 69 edges
8. `RemoteManagementTest` - 66 edges
9. `get_transient()` - 65 edges
10. `Sitepulse_Remote_Management` - 56 edges

## Surprising Connections (you probably didn't know these)
- `Project Structure & Module Organization` --references--> `Sitepulse_Plugin`  [INFERRED]
  AGENTS.md → class/plugin.php
- `When changing how SitePulse hooks in` --references--> `remove_action()`  [INFERRED]
  docs/COMPATIBILITY.md → tests/php/Support/WordPress.php
- `Architecture` --references--> `Sitepulse_CurLoader`  [INFERRED]
  docs/DEVELOPMENT.md → class/curloader.php
- `Architecture` --references--> `Sitepulse_Plugin`  [INFERRED]
  docs/DEVELOPMENT.md → class/plugin.php
- `Architecture` --references--> `Sitepulse_Plugin_Profiler`  [INFERRED]
  docs/DEVELOPMENT.md → class/plugin_profiler.php

## Import Cycles
- None detected.

## Hyperedges (group relationships)
- **SitePulse Core Monitoring Features** — readme_hook_level_timing, readme_slow_plugin_profiler, readme_per_page_tracking, readme_external_request_monitoring, readme_php_error_tracking [EXTRACTED 1.00]
- **SitePulse Logo Visual Elements** — assets_img_sitepulse_logo_sitepulse_logo, assets_img_sitepulse_logo_heartbeat_waveform, assets_img_sitepulse_logo_status_dots [INFERRED 0.85]

## Communities (264 total, 148 thin omitted)

### Community 0 - "bootstrap.esm.js"
Cohesion: 0.03
Nodes (59): addHandler(), allowedAttribute(), AttachmentMap, bootstrapDelegationHandler(), bootstrapHandler(), customEvents, Data, Default (+51 more)

### Community 1 - "bootstrap.bundle.min.js"
Cohesion: 0.10
Nodes (18): D(), F(), getDataAttributes(), I(), j(), k(), L(), M() (+10 more)

### Community 2 - "bootstrap.esm.min.js"
Cohesion: 0.04
Nodes (59): addHandler(), allowedAttribute(), AttachmentMap, bootstrapDelegationHandler(), bootstrapHandler(), customEvents, Data, Default (+51 more)

### Community 5 - "current_time"
Cohesion: 0.05
Nodes (10): Sitepulse_Error_Handler, ErrorHandlerRecoveryTest, ErrorHandlerTest, PetAssistantTemplateTest, PopulatedTemplateTest, sitepulse_test_seed_template_options(), sitepulse_test_template_data(), current_time() (+2 more)

### Community 6 - "bootstrap.js"
Cohesion: 0.06
Nodes (23): addHandler(), bootstrapDelegationHandler(), bootstrapHandler(), find(), findHandler(), focusableChildren(), getDataAttribute(), getDataAttributes() (+15 more)

### Community 8 - "Tooltip"
Cohesion: 0.08
Nodes (4): findShadowRoot(), getUID(), Popover, Tooltip

### Community 9 - "TemplateFactory"
Cohesion: 0.09
Nodes (5): Config, getElement(), isElement(), TemplateFactory, toType()

### Community 11 - "Sitepulse_Onboarding"
Cohesion: 0.07
Nodes (6): Sitepulse_Onboarding, Sitepulse_Setup, CoreRegressionTest, ProDetectionTest, SetupOnboardingTest, get_current_screen()

### Community 14 - "TemplateFactory"
Cohesion: 0.09
Nodes (5): Config, getElement(), isElement(), TemplateFactory, toType()

### Community 16 - "bootstrap.bundle.js"
Cohesion: 0.05
Nodes (58): addHandler(), areValidElements(), arrow(), bootstrapDelegationHandler(), bootstrapHandler(), computeAutoPlacement(), computeOffsets(), computeStyles() (+50 more)

### Community 17 - "Tooltip"
Cohesion: 0.09
Nodes (4): distanceAndSkiddingToXY(), offset(), Popover, Tooltip

### Community 18 - "backend.js"
Cohesion: 0.12
Nodes (20): animateLine(), basePulseEase(), buildPoints(), checkAIDiagnosticStatus(), checkVulnerabilities(), escapeHtml(), fetchAutoloadOptions(), _getEaseNameForSpike() (+12 more)

### Community 22 - ".fetch"
Cohesion: 0.19
Nodes (4): Sitepulse_Remote_Health, maybe_unserialize(), wp_rand(), wp_remote_get()

### Community 24 - "SitePulse"
Cohesion: 0.10
Nodes (20): Admin Bar Widget, Basic View, Core Web Vitals, Cron Job Management, Developer View, Email Blocking, Fatal-Error Detection, Health Score System (+12 more)

### Community 25 - "Tooltip"
Cohesion: 0.09
Nodes (4): findShadowRoot(), getUID(), Popover, Tooltip

### Community 26 - "Sitepulse_Remote_Backups"
Cohesion: 0.11
Nodes (3): {closure#6}(), Sitepulse_Remote_Backups, UpdraftPlus_Options

### Community 32 - "Carousel"
Cohesion: 0.14
Nodes (4): Carousel, getNextActiveElement(), isRTL(), isVisible()

### Community 33 - "RemoteUpdatesTest.php"
Cohesion: 0.05
Nodes (36): {closure#12}(), {closure#13}(), {closure#15}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#2}(), {closure#20}() (+28 more)

### Community 35 - "Backdrop"
Cohesion: 0.26
Nodes (5): Backdrop, execute(), executeAfterTransition(), getTransitionDurationFromElement(), triggerTransitionEnd()

### Community 37 - "getWindow"
Cohesion: 0.14
Nodes (35): applyStyles(), contains(), effect$1(), effect$2(), getBoundingClientRect(), getClientRectFromMixedType(), getClippingParents(), getCompositeRect() (+27 more)

### Community 38 - "RemoteRecoveryTest"
Cohesion: 0.05
Nodes (24): {closure#1}(), {closure#10}(), {closure#11}(), {closure#14}(), {closure#15}(), {closure#19}(), {closure#21}(), {closure#27}() (+16 more)

### Community 40 - "Offcanvas"
Cohesion: 0.12
Nodes (3): Modal, reflow(), ScrollBarHelper

### Community 41 - "bootstrap.min.js"
Cohesion: 0.11
Nodes (18): B(), D(), getDataAttributes(), H(), I(), j(), M(), N() (+10 more)

### Community 46 - "Sitepulse_Frontend"
Cohesion: 0.14
Nodes (4): Sitepulse_Frontend, FrontendAdminBarTest, Sitepulse_Test_Admin_Bar, FrontendTest

### Community 48 - ".response"
Cohesion: 0.05
Nodes (9): ApiCoverageTest, {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#7}(), {closure#8}() (+1 more)

### Community 50 - "Sitepulse_Plugin"
Cohesion: 0.15
Nodes (3): Sitepulse_Plugin, PluginAdditionalBehaviorTest, is_admin()

### Community 52 - "CoreAdditionalBehaviorTest"
Cohesion: 0.16
Nodes (6): Sitepulse_Product_Analytics, sitepulse_sanitize_param(), BrandingAnalyticsTest, absint(), sanitize_key(), wp_kses_post()

### Community 53 - "delete_option"
Cohesion: 0.07
Nodes (15): Sitepulse_Api_Service, Sitepulse_Remote_Client, ApiBaseTest, activate_plugin(), delete_option(), is_wp_error(), sanitize_text_field(), trailingslashit() (+7 more)

### Community 54 - "BaseComponent"
Cohesion: 0.09
Nodes (4): Alert, BaseComponent, Button, Toast

### Community 58 - "Dropdown"
Cohesion: 0.14
Nodes (4): Dropdown, enableDismissTrigger(), isDisabled(), noop()

### Community 62 - "Sitepulse_Getting_Started"
Cohesion: 0.08
Nodes (7): Sitepulse_Getting_Started, Sitepulse_Monitoring, {closure#3}(), GettingStartedTest, get_current_user_id(), get_user_meta(), update_user_meta()

### Community 63 - "RemoteApiMockTest"
Cohesion: 0.21
Nodes (3): {closure#1}(), {closure#2}(), RemoteApiMockTest

### Community 65 - "onboarding.js"
Cohesion: 0.33
Nodes (14): bindEvents(), dismissOnboarding(), goToStep(), handleFinish(), handleKeys(), handleNext(), handlePrev(), handleSkip() (+6 more)

### Community 66 - "RemoteClientTest"
Cohesion: 0.15
Nodes (5): {closure#1}(), {closure#2}(), {closure#3}(), RemoteClientTest, {closure#1}()

### Community 67 - "apply_filters"
Cohesion: 0.09
Nodes (6): Sitepulse_Profiler, ProfilerCompatibilityTest, ProfilerTest, {closure#2}(), apply_filters(), wp_normalize_path()

### Community 68 - "blueprint.json"
Cohesion: 0.12
Nodes (16): Automated Test Setup, WordPress Playground, features, networking, landingPage, meta, author, categories (+8 more)

### Community 69 - "TemplateRenderingTest"
Cohesion: 0.14
Nodes (3): add_settings_section(), {closure#1}(), TemplateRenderingTest

### Community 70 - "BaseComponent"
Cohesion: 0.11
Nodes (3): BaseComponent, Button, Config

### Community 71 - ".time"
Cohesion: 0.13
Nodes (3): site_url(), wp_login_url(), wp_schedule_single_event()

### Community 74 - "BaseComponent"
Cohesion: 0.13
Nodes (3): Alert, BaseComponent, Button

### Community 75 - "with"
Cohesion: 0.06
Nodes (38): runs-on, steps, XDEBUG_MODE, runs-on, steps, strategy, jobs, coverage (+30 more)

### Community 76 - "ScrollSpy"
Cohesion: 0.17
Nodes (3): getNextActiveElement(), isVisible(), ScrollSpy

### Community 77 - "Modal"
Cohesion: 0.12
Nodes (3): Modal, reflow(), ScrollBarHelper

### Community 78 - "Sitepulse_Remote_Inventory"
Cohesion: 0.14
Nodes (10): Sitepulse_Remote_Inventory, get_bloginfo(), get_core_updates(), get_plugins(), get_site_option(), get_site_transient(), get_template(), wp_get_themes() (+2 more)

### Community 80 - "ScrollSpy"
Cohesion: 0.18
Nodes (3): enableDismissTrigger(), isDisabled(), ScrollSpy

### Community 81 - "easy-mode.js"
Cohesion: 0.12
Nodes (3): getScoreColor(), initPetAssistant(), initScoreRings()

### Community 82 - "PageAnalysisTest"
Cohesion: 0.13
Nodes (3): PageAnalysisTest, remove_query_arg(), wp_generate_password()

### Community 83 - "plugin_basename"
Cohesion: 0.08
Nodes (11): gethostbyname(), gethostname(), register_activation_hook(), register_deactivation_hook(), {closure#1}(), register_activation_hook(), register_deactivation_hook(), restore_current_blog() (+3 more)

### Community 86 - "current_user_can"
Cohesion: 0.13
Nodes (12): {closure#1}(), MonitoringTest, check_admin_referer(), check_ajax_referer(), current_user_can(), delete_user_meta(), Sitepulse_Test_Die, Sitepulse_Test_Json_Response (+4 more)

### Community 89 - "RestApiTest"
Cohesion: 0.07
Nodes (3): Sitepulse_AI_Diagnostic_Cron, ApiRegressionTest, RestApiTest

### Community 90 - "Sitepulse_Remote_Events"
Cohesion: 0.20
Nodes (3): Sitepulse_Remote_Events, doing_action(), get_file_data()

### Community 101 - ".check_in"
Cohesion: 0.17
Nodes (4): RemoteManagementTest, sitepulse_test_remote_refusals(), sitepulse_test_remote_request_body(), sitepulse_test_remote_response()

### Community 102 - "Sitepulse_Remote_Recovery"
Cohesion: 0.10
Nodes (9): Sitepulse_Remote_Recovery, Automatic_Upgrader_Skin, wp_cache_flush(), wp_clean_plugins_cache(), wp_clean_themes_cache(), wp_clear_scheduled_hook(), wp_unschedule_event(), wp_update_plugins() (+1 more)

### Community 104 - "sitepulse_global.js"
Cohesion: 0.36
Nodes (5): _getAlertsContainer(), _hideAndRemove(), showAlert(), showConfirm(), showToast()

### Community 106 - "Repository Guidelines"
Cohesion: 0.25
Nodes (7): Build, Test, and Development Commands, Coding Style & Naming Conventions, Commit & Pull Request Guidelines, graphify, Project Structure & Module Organization, Repository Guidelines, Testing Guidelines

### Community 107 - "SitePulse Logo"
Cohesion: 0.50
Nodes (4): Heartbeat Waveform, SitePulse, SitePulse Logo, Status Indicator Dots

### Community 108 - "WordPress Pulse Logo"
Cohesion: 0.67
Nodes (3): Pulse Waveform, WordPress, WordPress Pulse Logo

### Community 110 - "page-analysis.js"
Cohesion: 0.15
Nodes (20): api(), card(), el(), format(), icon(), metric(), renderBreakdown(), row() (+12 more)

### Community 116 - "update_option"
Cohesion: 0.06
Nodes (18): {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#15}(), {closure#17}(), {closure#18}() (+10 more)

### Community 117 - "do_action"
Cohesion: 0.22
Nodes (3): {closure#1}(), RemoteEventsTest, do_action()

### Community 118 - "Sitepulse_Settings"
Cohesion: 0.07
Nodes (7): Sitepulse_Settings, ActionSchedulerTest, SettingsTest, ActionScheduler_Store, _get_cron_array(), remove_action(), remove_filter()

### Community 120 - "appserver"
Cohesion: 0.08
Nodes (25): build_as_root, overrides, ssl, type, via, webroot, xdebug, database (+17 more)

### Community 121 - "home_url"
Cohesion: 0.08
Nodes (20): Sitepulse_Easy_Mode, {closure#1}(), {closure#1}(), EasyModeTest, {closure#6}(), add_query_arg(), admin_url(), esc_html_e() (+12 more)

### Community 136 - "VersionBumpTest"
Cohesion: 0.09
Nodes (7): sitepulse_read_php_coverage(), sitepulse_apply_version_bump(), sitepulse_next_version(), sitepulse_plan_version_bump(), sitepulse_version_locations(), CoverageGateTest, VersionBumpTest

### Community 138 - "Sitepulse_CurLoader"
Cohesion: 0.14
Nodes (3): CurLoaderTest, HttpOriginTest, StoredDataWritePathsTest

### Community 139 - "Sitepulse_Test_Backups"
Cohesion: 0.09
Nodes (10): Commands, Development guide, Repo workflow, Testing notes, BackWPup, Sitepulse_Test_Backups, Sitepulse_Test_Backwpup_Destination, Updraft_Restorer (+2 more)

### Community 140 - "SitePulse — See What's Powering (or Slowing) Your Site"
Cohesion: 0.17
Nodes (11): Configuration, Contributing, FAQ, License, Measured Footprint, Reporting bugs, Requirements, Screenshots (+3 more)

### Community 144 - "Key Features"
Cohesion: 0.40
Nodes (5): External Request Monitoring, Key Features, Performance Profiling, Site Health & Stability, Smart Experience

### Community 145 - "Privacy First"
Cohesion: 0.67
Nodes (3): Core Monitoring, Optional Cloud Features, Privacy First

### Community 146 - "composer.json"
Cohesion: 0.11
Nodes (17): config, allow-plugins, platform, sort-packages, description, license, name, php (+9 more)

### Community 147 - "SitePulse Pro"
Cohesion: 0.67
Nodes (3): SitePulse Pro Waitlist, SitePulse Pro, SQL Query Monitor

### Community 150 - "PresentationWordPress.php"
Cohesion: 0.10
Nodes (13): {closure#2}(), {closure#3}(), date_i18n(), do_settings_sections(), get_locale(), load_textdomain(), _n(), submit_button() (+5 more)

### Community 151 - "RemoteInstallTest.php"
Cohesion: 0.09
Nodes (15): {closure#1}(), {closure#11}(), {closure#15}(), {closure#17}(), {closure#18}(), {closure#20}(), {closure#21}(), {closure#22}() (+7 more)

### Community 152 - "onboarding.test.cjs"
Cohesion: 0.22
Nodes (8): analysisI18n, analysisServer(), assert, globals(), i18n, report, setup(), test

### Community 157 - "Sitepulse_Backend"
Cohesion: 0.14
Nodes (3): Sitepulse_Backend, BackendCoverageTest, remove_all_actions()

### Community 158 - "Architecture"
Cohesion: 0.19
Nodes (12): inc/ helpers, To investigate, Architecture, sitepulse_detect_first_position_conflict(), sitepulse_is_first_plugin(), Sitepulse_Loader, sitepulse_move_to_first_position(), sitepulse_reorder_active_plugins_for_conflict() (+4 more)

### Community 159 - "browser"
Cohesion: 0.12
Nodes (18): assert, page(), settle(), test, assert, localization, setup(), test (+10 more)

### Community 160 - "backend.test.cjs"
Cohesion: 0.24
Nodes (8): assert, autoloadResponse, loadOptions(), memoryResponse, setup(), test, jsonResponse(), server()

### Community 163 - "oi"
Cohesion: 0.21
Nodes (24): be(), Ce(), De(), _e(), ei(), Fe(), ge(), Ie() (+16 more)

### Community 164 - "WP_REST_Request"
Cohesion: 0.09
Nodes (40): {closure#2}(), sitepulse_check_ai_diagnostic_status_api(), sitepulse_check_memory(), sitepulse_check_vulnerabilities_api(), sitepulse_complete_onboarding(), sitepulse_dismiss_blocking_note(), sitepulse_dismiss_getting_started(), sitepulse_dismiss_onboarding() (+32 more)

### Community 165 - "Sitepulse_Remote_Management"
Cohesion: 0.09
Nodes (4): Sitepulse_Remote_Management, human_time_diff(), is_multisite(), wp_generate_uuid4()

### Community 166 - "coverage.cjs"
Cohesion: 0.17
Nodes (7): coverage, { createCoverageMap }, { createInstrumenter }, directory, fs, path, sources

### Community 167 - "browser.cjs"
Cohesion: 0.13
Nodes (14): assert, test, assert, test, assert, test, assert, fs (+6 more)

### Community 168 - "get_transient"
Cohesion: 0.14
Nodes (6): CronTest, has_action(), has_filter(), set_transient(), sitepulse_test_callback_id(), wp_get_scheduled_event()

### Community 169 - ".reset"
Cohesion: 0.25
Nodes (3): {closure#1}(), {closure#2}(), HarnessIsolationTest

### Community 171 - "DiagnosticTemplateCoverageTest"
Cohesion: 0.12
Nodes (3): {closure#1}(), {closure#2}(), DiagnosticTemplateCoverageTest

### Community 172 - "remaining-browser-behavior.test.cjs"
Cohesion: 0.33
Nodes (4): assert, backend(), memory, test

### Community 173 - "js-coverage.cjs"
Cohesion: 0.13
Nodes (13): context, coverage, { createContext }, { createCoverageMap }, destination, directory, fs, path (+5 more)

### Community 174 - "get_option"
Cohesion: 0.08
Nodes (9): ApiServiceTest, {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#7}(), {closure#9}(), sitepulse_test_recent_stat() (+1 more)

### Community 176 - "Deprecating code"
Cohesion: 0.06
Nodes (27): 1. Find who uses it, 2. Move the code first, 3. Mark the old name, 4. Test it, 5. Announce it, 6. Remove it, Actions and filters, Checklist (+19 more)

### Community 180 - "AI Diagnostics"
Cohesion: 0.40
Nodes (5): AI Diagnostic Reports, AI Diagnostics, api.sitepulse.me, Google PageSpeed Integration, Google PageSpeed Insights

### Community 182 - "WordPress.php"
Cohesion: 0.07
Nodes (37): get_permalink(), get_the_title(), add_menu_page(), add_option(), add_submenu_page(), did_action(), fastcgi_finish_request(), get_num_queries() (+29 more)

### Community 183 - "Sitepulse_Page_Tracker"
Cohesion: 0.11
Nodes (3): Sitepulse_Page_Tracker, PageTrackerTest, sitepulse_test_post_type()

### Community 184 - ".store_whitelabel_data"
Cohesion: 0.22
Nodes (3): Sitepulse_Whitelabel_Service, sanitize_hex_color(), wp_parse_args()

### Community 185 - "Sitepulse_Plugin"
Cohesion: 0.15
Nodes (6): Browser assets in assets/, class/ components, Prebuilt Assets, Sitepulse_Plugin, PHP views in templates/, Translations in languages/

### Community 187 - "package.json"
Cohesion: 0.13
Nodes (19): description, devDependencies, istanbul-lib-coverage@^3.2.2, istanbul-lib-instrument@^6.0.3, istanbul-lib-report@^3.0.1, istanbul-reports@^3.2.0, jquery@3.7.1, jsdom@26.1.0 (+11 more)

### Community 191 - "page-analysis.test.cjs"
Cohesion: 0.22
Nodes (5): assert, data, i18n, setup(), test

### Community 200 - "Dashboard (portal) endpoints"
Cohesion: 0.05
Nodes (39): API → site, Backup commands, Backup preset format, Backup warnings, Commands, Connecting a site to an account, Dashboard (portal) endpoints, Development (+31 more)

### Community 202 - "B"
Cohesion: 0.12
Nodes (3): B, U, W

### Community 203 - "add_filter"
Cohesion: 0.14
Nodes (9): {closure#3}(), {closure#4}(), {closure#5}(), {closure#7}(), {closure#8}(), {closure#6}(), {closure#10}(), add_filter() (+1 more)

### Community 204 - "Installation"
Cohesion: 0.67
Nodes (3): Installation, Option 1 — WordPress Playground (no install), Option 2 — Standard install

### Community 207 - "sitepulse_test_site_pages"
Cohesion: 0.33
Nodes (5): {closure#1}(), {closure#3}(), {closure#29}(), {closure#58}(), sitepulse_test_site_pages()

### Community 211 - "Sitepulse_Plugin_Profiler"
Cohesion: 0.07
Nodes (6): Sitepulse_Plugin_Profiler, Sitepulse_Utils, sitepulse_collect_plugin_data(), CoreAdditionalBehaviorTest, PluginProfilerTest, UtilsTest

### Community 217 - "Sitepulse_Test_Local_Filesystem"
Cohesion: 0.19
Nodes (3): {closure#2}(), {closure#3}(), Sitepulse_Test_Local_Filesystem

### Community 220 - "Sitepulse_CurLoader"
Cohesion: 0.12
Nodes (4): Sitepulse_CurLoader, {closure#1}(), {closure#2}(), wp_debug_backtrace_summary()

### Community 221 - "RemoteManagement.php"
Cohesion: 0.13
Nodes (11): BackWPup_JobTypes, {closure#2}(), Core_Upgrader, Plugin_Upgrader, Sitepulse_Test_Updraft_Admin, Sitepulse_Test_Upgrader, Sitepulse_Test_Upgrades, Theme_Upgrader (+3 more)

### Community 228 - "BaseComponent"
Cohesion: 0.11
Nodes (3): BaseComponent, Button, Config

### Community 232 - "pi"
Cohesion: 0.16
Nodes (5): ci(), je(), li(), si(), pi

### Community 235 - "wp_next_scheduled"
Cohesion: 0.11
Nodes (9): Sitepulse_Remote_Updates, {closure#1}(), {closure#2}(), disk_free_space(), get_filesystem_method(), get_theme_root(), update_site_option(), wp_doing_cron() (+1 more)

### Community 238 - "Backdrop"
Cohesion: 0.26
Nodes (5): Backdrop, execute(), executeAfterTransition(), getTransitionDurationFromElement(), triggerTransitionEnd()

### Community 242 - "Sitepulse_Cron_Fallback"
Cohesion: 0.14
Nodes (5): Sitepulse_Cron_Fallback, Sitepulse_Cron_Manager, {closure#1}(), {closure#2}(), {closure#3}()

### Community 255 - "RemoteConnectionTest.php"
Cohesion: 0.17
Nodes (5): {closure#1}(), {closure#10}(), {closure#11}(), {closure#5}(), {closure#9}()

### Community 256 - "scripts"
Cohesion: 0.40
Nodes (5): scripts, coverage:js, test, test:coverage, test:js

### Community 259 - "Ie"
Cohesion: 0.20
Nodes (5): bi(), ke(), mi(), s(), Ie

### Community 265 - "RemoteBackupCommandsTest.php"
Cohesion: 0.22
Nodes (3): {closure#3}(), {closure#4}(), {closure#5}()

### Community 269 - "delete_transient"
Cohesion: 0.11
Nodes (6): {closure#2}(), {closure#4}(), {closure#6}(), {closure#1}(), delete_transient(), {closure#1}()

## Knowledge Gaps
- **37 isolated node(s):** `Heartbeat Waveform`, `SitePulse`, `Status Indicator Dots`, `Pulse Waveform`, `WordPress` (+32 more)
  These have ≤1 connection - possible missing edges or undocumented components. (Counts symbols only; 1455 node(s) total have ≤1 connection when file, concept and rationale nodes are included.)
- **148 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Sitepulse_Test_Case` connect `Sitepulse_Test_Case` to `current_time`, `VersionBumpTest`, `Sitepulse_CurLoader`, `Sitepulse_Onboarding`, `RemoteConnectionTest`, `EasyModeSaveQueriesTest`, `StoredDataRobustnessTest`, `AdminAccessTest`, `Sitepulse_Remote_Activity`, `BackendTest`, `Sitepulse_Backend`, `LifecycleTest`, `RemoteBackupCommandsTest`, `RemoteRecoveryTest`, `get_transient`, `.reset`, `DiagnosticTemplateCoverageTest`, `get_option`, `Sitepulse_Frontend`, `.response`, `RemoteUpdatesTest`, `Sitepulse_Plugin`, `RemoteInstallTest`, `CoreAdditionalBehaviorTest`, `delete_option`, `Sitepulse_Page_Tracker`, `OptionalViewIntegrationTest`, `Sitepulse_Getting_Started`, `RemoteApiMockTest`, `RemoteClientTest`, `apply_filters`, `TemplateRenderingTest`, `RecentDashboardTest`, `RemoteInventoryTest`, `CoreVariantsTest`, `PageAnalysisTest`, `Sitepulse_Plugin_Profiler`, `ApiVariantsTest`, `RemoteVariantsTest`, `current_user_can`, `.setUp`, `plugin_basename`, `RestApiTest`, `RestCoverageTest`, `RemoteBackupsTest`, `ErrorHandlerVariantsTest`, `PluginTest`, `RecentActivityTest`, `.check_in`, `TemplateTest`, `CronCoverageTest`, `Sitepulse_Settings`, `do_action`, `home_url`?**
  _High betweenness centrality (0.047) - this node is a cross-community bridge._
- **Are the 345 inferred relationships involving `update_option()` (e.g. with `.save()` and `.make_api_request()`) actually correct?**
  _`update_option()` has 345 INFERRED edges - model-reasoned connections that need verification._
- **What connects `Heartbeat Waveform`, `SitePulse`, `Status Indicator Dots` to the rest of the system?**
  _37 weakly-connected nodes found - possible documentation gaps or missing edges._
- **Should `bootstrap.esm.js` be split into smaller, more focused modules?**
  _Cohesion score 0.032432432432432434 - nodes in this community are weakly interconnected._
- **Why does `get_option()` connect `get_option` to `current_time`, `Sitepulse_CurLoader`, `Sitepulse_Onboarding`, `Sitepulse_Test_Backups`, `RemoteConnectionTest`, `AdminAccessTest`, `Sitepulse_Page_Analysis`, `Sitepulse_Remote_Activity`, `Sitepulse_Remote_Backups`, `Sitepulse_Backend`, `Architecture`, `WP_REST_Request`, `Sitepulse_Remote_Management`, `RemoteBackupCommandsTest`, `RemoteRecoveryTest`, `get_transient`, `RemoteUpdatesTest`, `.response`, `RemoteBackupsTest.php`, `RemoteInstallTest`, `CoreAdditionalBehaviorTest`, `delete_option`, `WordPress.php`, `home_url`, `.store_whitelabel_data`, `RemoteUpdatesTest`, `Sitepulse_Remote_Install`, `Sitepulse_Getting_Started`, `RemoteApiMockTest`, `apply_filters`, `.time`, `sitepulse_test_site_pages`, `PageAnalysisTest`, `Sitepulse_Plugin_Profiler`, `RestApiTest`, `RestCoverageTest`, `RemoteManagement.php`, `RemoteBackupsTest`, `.check_in`, `Sitepulse_Remote_Recovery`, `wp_next_scheduled`, `Sitepulse_Cron_Fallback`, `update_option`, `do_action`, `Sitepulse_Settings`?**
  _High betweenness centrality (0.041) - this node is a cross-community bridge._
- **Are the 258 inferred relationships involving `get_option()` (e.g. with `.stored()` and `.check_ai_diagnostic_status()`) actually correct?**
  _`get_option()` has 258 INFERRED edges - model-reasoned connections that need verification._
- **Should `bootstrap.bundle.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.09879032258064516 - nodes in this community are weakly interconnected._