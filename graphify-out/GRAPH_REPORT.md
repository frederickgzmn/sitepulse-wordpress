# Graph Report - sitepulse  (2026-12-21)

## Corpus Check
- 199 files · ~286,875 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 11 file(s) not represented in the graph (top: .map 7, (none) 2, .pot 1)

## Summary
- 5223 nodes · 13062 edges · 260 communities (119 shown, 141 thin omitted)
- Extraction: 82% EXTRACTED · 18% INFERRED · 0% AMBIGUOUS · INFERRED: 2379 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `002dc283`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- bootstrap.esm.js
- bootstrap.bundle.min.js
- bootstrap.esm.min.js
- Tooltip
- Nt
- Sitepulse_Error_Handler
- bootstrap.js
- Toast
- Tooltip
- TemplateFactory
- Carousel
- Sitepulse_Onboarding
- St
- BaseComponent
- TemplateFactory
- Fi
- bootstrap.bundle.js
- Tooltip
- backend.js
- Fs
- TemplateFactory
- Collapse
- Architecture
- .response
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
- RemoteRecoveryTest.php
- Backdrop
- Offcanvas
- bootstrap.min.js
- be
- Offcanvas
- R
- Offcanvas
- Sitepulse_Frontend
- RemoteUpdatesTest
- Sitepulse_Remote_Events
- Tab
- RemoteRecoveryTest
- remove
- CoreAdditionalBehaviorTest
- .send_website_data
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
- PopulatedTemplateTest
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
- Sitepulse_Page_Analysis
- plugin_basename
- Ss
- ScrollSpy
- current_user_can
- .is_dir
- R
- RestApiTest
- RestCoverageTest
- AutoloadRestApiTest
- Qn
- ScrollBarHelper
- RemoteBackupsTest
- Backdrop
- ErrorHandlerVariantsTest
- Zi
- Ce
- Es
- PluginTest
- RemoteManagementTest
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
- .enqueue_styles_and_scripts
- VersionBumpTest
- Sitepulse_CurLoader
- Sitepulse_Test_Backups
- SitePulse — See What's Powering (or Slowing) Your Site
- RemoteConnectionTest
- .reset
- Key Features
- Privacy First
- composer.json
- SitePulse Pro
- taste.md
- Sitepulse_Admin_Access
- PresentationWordPress.php
- StoredDataRobustnessTest
- onboarding.test.cjs
- Sitepulse_Remote_Activity
- BackendTest
- ps
- Modal
- Sitepulse_Backend
- ErrorHandlerTest
- browser
- backend.test.cjs
- Ln
- LifecycleTest
- FocusTrap
- WP_Error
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
- Automated tests
- RemoteBackupsTest.php
- TemplateRenderingTest
- .is_paused
- Swipe
- WordPress.php
- Sitepulse_Page_Tracker
- detectOverflow
- Sitepulse_Plugin
- OptionalViewIntegrationTest
- package.json
- mo
- Sitepulse_Test_Theme
- .getInstance
- page-analysis.test.cjs
- Sitepulse_SSL_Health
- pro-loader-boundary.php
- CLAUDE.md
- Sitepulse_Test_Filesystem
- remote-connection.js
- Dashboard (portal) endpoints
- StoredDataWritePathsTest
- B
- add_action
- AI Diagnostics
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
- Sitepulse_Plugin
- .schedule_status_check
- Installation
- Sitepulse_CurLoader
- Sitepulse_Test_Upgrader
- preventOverflow
- sitepulse_test_subprocess
- .restore
- .backwpup_configure
- BaseComponent
- Collapse
- qt
- Sitepulse_Test_Case
- pi
- Collapse
- Qt
- Sitepulse_Remote_Updates
- sitepulse_sanitize_param
- build-zip.sh
- Backdrop
- admin-access.js
- ProfilerCompatibilityTest
- Sitepulse_Cron_Fallback
- Swipe
- .backwpup_status
- get_transient
- PetAssistantTemplateTest
- popperGenerator
- profiler.php
- RecentActivityTest
- ApiServiceTest.php
- .backwpup_backup_now
- ProfilerTest.php
- an
- RemoteConnectionTest.php
- scripts
- ActionSchedulerTest
- DirectAccessTemplateTest

## God Nodes (most connected - your core abstractions)
1. `update_option()` - 309 edges
2. `get_option()` - 222 edges
3. `Sitepulse_Test_WP` - 86 edges
4. `RemoteUpdatesTest` - 76 edges
5. `RemoteRecoveryTest` - 73 edges
6. `Sitepulse_Test_Case` - 71 edges
7. `RemoteManagementTest` - 58 edges
8. `WP_Error` - 58 edges
9. `get_transient()` - 57 edges
10. `WP_REST_Request` - 56 edges

## Surprising Connections (you probably didn't know these)
- `Testing notes` --references--> `Sitepulse_Test_Backups`  [INFERRED]
  CLAUDE.md → tests/php/Support/RemoteManagement.php
- `Project Structure & Module Organization` --references--> `Sitepulse_Plugin`  [INFERRED]
  AGENTS.md → class/plugin.php
- `Architecture` --references--> `DiagnosticTemplateCoverageTest`  [INFERRED]
  CLAUDE.md → tests/php/DiagnosticTemplateCoverageTest.php
- `Architecture` --references--> `Sitepulse_Remote_Activity`  [INFERRED]
  CLAUDE.md → class/remote_activity.php
- `Architecture` --references--> `Sitepulse_Remote_Management`  [INFERRED]
  CLAUDE.md → class/remote_management.php

## Import Cycles
- None detected.

## Hyperedges (group relationships)
- **SitePulse Core Monitoring Features** — readme_hook_level_timing, readme_slow_plugin_profiler, readme_per_page_tracking, readme_external_request_monitoring, readme_php_error_tracking [EXTRACTED 1.00]
- **SitePulse Logo Visual Elements** — assets_img_sitepulse_logo_sitepulse_logo, assets_img_sitepulse_logo_heartbeat_waveform, assets_img_sitepulse_logo_status_dots [INFERRED 0.85]

## Communities (260 total, 141 thin omitted)

### Community 0 - "bootstrap.esm.js"
Cohesion: 0.03
Nodes (59): addHandler(), allowedAttribute(), AttachmentMap, bootstrapDelegationHandler(), bootstrapHandler(), customEvents, Data, Default (+51 more)

### Community 1 - "bootstrap.bundle.min.js"
Cohesion: 0.09
Nodes (45): be(), bi(), Ce(), D(), De(), _e(), ei(), F() (+37 more)

### Community 2 - "bootstrap.esm.min.js"
Cohesion: 0.04
Nodes (59): addHandler(), allowedAttribute(), AttachmentMap, bootstrapDelegationHandler(), bootstrapHandler(), customEvents, Data, Default (+51 more)

### Community 5 - "Sitepulse_Error_Handler"
Cohesion: 0.13
Nodes (6): Sitepulse_Error_Handler, ErrorHandlerRecoveryTest, {closure#15}(), {closure#20}(), {closure#2}(), current_time()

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

### Community 13 - "BaseComponent"
Cohesion: 0.09
Nodes (4): Backdrop, Config, sanitizeHtml(), TemplateFactory

### Community 14 - "TemplateFactory"
Cohesion: 0.10
Nodes (5): Config, getElement(), isElement(), TemplateFactory, toType()

### Community 16 - "bootstrap.bundle.js"
Cohesion: 0.06
Nodes (26): addHandler(), bootstrapDelegationHandler(), bootstrapHandler(), find(), findHandler(), focusableChildren(), getDataAttribute(), getDataAttributes() (+18 more)

### Community 18 - "backend.js"
Cohesion: 0.12
Nodes (20): animateLine(), basePulseEase(), buildPoints(), checkAIDiagnosticStatus(), checkVulnerabilities(), escapeHtml(), fetchAutoloadOptions(), _getEaseNameForSpike() (+12 more)

### Community 20 - "TemplateFactory"
Cohesion: 0.12
Nodes (3): Config, sanitizeHtml(), TemplateFactory

### Community 22 - "Architecture"
Cohesion: 0.20
Nodes (4): Sitepulse_Remote_Health, maybe_unserialize(), wp_normalize_path(), wp_rand()

### Community 23 - ".response"
Cohesion: 0.07
Nodes (4): ApiCoverageTest, ApiRegressionTest, {closure#3}(), {closure#28}()

### Community 24 - "SitePulse"
Cohesion: 0.10
Nodes (20): Admin Bar Widget, Basic View, Core Web Vitals, Cron Job Management, Developer View, Email Blocking, Fatal-Error Detection, Health Score System (+12 more)

### Community 25 - "Tooltip"
Cohesion: 0.09
Nodes (4): findShadowRoot(), getUID(), Popover, Tooltip

### Community 30 - "Carousel"
Cohesion: 0.14
Nodes (4): Carousel, getNextActiveElement(), isRTL(), isVisible()

### Community 32 - "Carousel"
Cohesion: 0.14
Nodes (4): Carousel, getNextActiveElement(), isRTL(), isVisible()

### Community 33 - "RemoteUpdatesTest.php"
Cohesion: 0.06
Nodes (29): {closure#13}(), {closure#16}(), {closure#17}(), {closure#18}(), {closure#2}(), {closure#22}(), {closure#23}(), {closure#25}() (+21 more)

### Community 35 - "Backdrop"
Cohesion: 0.26
Nodes (5): Backdrop, execute(), executeAfterTransition(), getTransitionDurationFromElement(), triggerTransitionEnd()

### Community 36 - "RemoteBackupCommandsTest"
Cohesion: 0.10
Nodes (4): {closure#3}(), {closure#4}(), {closure#5}(), RemoteBackupCommandsTest

### Community 37 - "getWindow"
Cohesion: 0.19
Nodes (24): applyStyles(), contains(), effect$1(), effect$2(), getBoundingClientRect(), getClippingParents(), getComputedStyle$1(), getContainingBlock() (+16 more)

### Community 38 - "RemoteRecoveryTest.php"
Cohesion: 0.05
Nodes (22): {closure#1}(), {closure#10}(), {closure#14}(), {closure#15}(), {closure#19}(), {closure#21}(), {closure#28}(), {closure#29}() (+14 more)

### Community 40 - "Offcanvas"
Cohesion: 0.09
Nodes (4): Modal, Offcanvas, reflow(), ScrollBarHelper

### Community 41 - "bootstrap.min.js"
Cohesion: 0.10
Nodes (19): B(), D(), getDataAttributes(), H(), I(), j(), M(), N() (+11 more)

### Community 46 - "Sitepulse_Frontend"
Cohesion: 0.14
Nodes (4): Sitepulse_Frontend, FrontendAdminBarTest, Sitepulse_Test_Admin_Bar, FrontendTest

### Community 47 - "RemoteUpdatesTest"
Cohesion: 0.12
Nodes (3): RemoteUpdatesTest, delete_option(), wp_next_scheduled()

### Community 52 - "CoreAdditionalBehaviorTest"
Cohesion: 0.06
Nodes (9): Sitepulse_Product_Analytics, Sitepulse_Utils, Sitepulse_Whitelabel_Service, BrandingAnalyticsTest, CoreAdditionalBehaviorTest, sanitize_hex_color(), sanitize_key(), wp_parse_args() (+1 more)

### Community 53 - ".send_website_data"
Cohesion: 0.13
Nodes (8): Sitepulse_Api_Service, ApiBaseTest, sanitize_text_field(), wp_json_encode(), wp_parse_url(), wp_remote_post(), wp_remote_retrieve_body(), wp_remote_retrieve_response_code()

### Community 54 - "BaseComponent"
Cohesion: 0.08
Nodes (4): Alert, BaseComponent, Button, Toast

### Community 62 - "Sitepulse_Getting_Started"
Cohesion: 0.14
Nodes (6): Sitepulse_Getting_Started, {closure#3}(), GettingStartedTest, get_current_user_id(), get_user_meta(), update_user_meta()

### Community 63 - "RemoteApiMockTest"
Cohesion: 0.24
Nodes (3): {closure#1}(), {closure#2}(), RemoteApiMockTest

### Community 65 - "onboarding.js"
Cohesion: 0.33
Nodes (14): bindEvents(), dismissOnboarding(), goToStep(), handleFinish(), handleKeys(), handleNext(), handlePrev(), handleSkip() (+6 more)

### Community 66 - "RemoteClientTest"
Cohesion: 0.14
Nodes (5): {closure#1}(), {closure#2}(), {closure#3}(), RemoteClientTest, {closure#1}()

### Community 67 - "apply_filters"
Cohesion: 0.10
Nodes (4): Sitepulse_Profiler, ProfilerCompatibilityTest, ProfilerTest, apply_filters()

### Community 68 - "blueprint.json"
Cohesion: 0.12
Nodes (16): Automated Test Setup, WordPress Playground, features, networking, landingPage, meta, author, categories (+8 more)

### Community 69 - "PopulatedTemplateTest"
Cohesion: 0.20
Nodes (3): PopulatedTemplateTest, sitepulse_test_seed_template_options(), sitepulse_test_template_data()

### Community 70 - "BaseComponent"
Cohesion: 0.12
Nodes (3): Alert, BaseComponent, Button

### Community 71 - ".time"
Cohesion: 0.14
Nodes (4): human_time_diff(), site_url(), wp_login_url(), wp_schedule_single_event()

### Community 74 - "BaseComponent"
Cohesion: 0.08
Nodes (4): Alert, BaseComponent, Button, Toast

### Community 75 - "with"
Cohesion: 0.06
Nodes (38): runs-on, steps, XDEBUG_MODE, runs-on, steps, strategy, jobs, coverage (+30 more)

### Community 76 - "ScrollSpy"
Cohesion: 0.12
Nodes (4): enableDismissTrigger(), FocusTrap, isDisabled(), ScrollSpy

### Community 77 - "Modal"
Cohesion: 0.13
Nodes (3): Modal, reflow(), ScrollBarHelper

### Community 78 - "Sitepulse_Remote_Inventory"
Cohesion: 0.20
Nodes (6): Sitepulse_Remote_Inventory, get_bloginfo(), get_filesystem_method(), get_site_option(), is_plugin_active(), wp_is_file_mod_allowed()

### Community 80 - "ScrollSpy"
Cohesion: 0.20
Nodes (3): enableDismissTrigger(), isDisabled(), ScrollSpy

### Community 81 - "easy-mode.js"
Cohesion: 0.12
Nodes (3): getScoreColor(), initPetAssistant(), initScoreRings()

### Community 82 - "Sitepulse_Page_Analysis"
Cohesion: 0.06
Nodes (6): Sitepulse_Page_Analysis, {closure#1}(), PageAnalysisTest, wc_get_page_id(), number_format_i18n(), wp_generate_password()

### Community 83 - "plugin_basename"
Cohesion: 0.11
Nodes (13): inc/ helpers, {closure#1}(), sitepulse_detect_first_position_conflict(), sitepulse_is_first_plugin(), sitepulse_move_to_first_position(), gethostbyname(), gethostname(), register_activation_hook() (+5 more)

### Community 86 - "current_user_can"
Cohesion: 0.11
Nodes (15): Sitepulse_Easy_Mode, {closure#1}(), check_admin_referer(), check_ajax_referer(), current_user_can(), esc_html__(), Sitepulse_Test_Die, Sitepulse_Test_Json_Response (+7 more)

### Community 87 - ".is_dir"
Cohesion: 0.18
Nodes (3): {closure#19}(), {closure#49}(), {closure#50}()

### Community 88 - "R"
Cohesion: 0.10
Nodes (3): G, R, ts

### Community 89 - "RestApiTest"
Cohesion: 0.09
Nodes (3): {closure#2}(), sitepulse_register_route(), RestApiTest

### Community 91 - "AutoloadRestApiTest"
Cohesion: 0.18
Nodes (4): sitepulse_get_autoload_options(), sitepulse_get_protected_options(), sitepulse_update_autoload_option(), AutoloadRestApiTest

### Community 98 - "Ce"
Cohesion: 0.27
Nodes (3): ri(), we(), Ce

### Community 101 - "RemoteManagementTest"
Cohesion: 0.19
Nodes (3): RemoteManagementTest, sitepulse_test_remote_request_body(), sitepulse_test_remote_response()

### Community 102 - "Sitepulse_Remote_Recovery"
Cohesion: 0.10
Nodes (9): {closure#2}(), {closure#3}(), {closure#4}(), {closure#6}(), Sitepulse_Remote_Recovery, sitepulse_reorder_active_plugins_for_conflict(), {closure#11}(), delete_transient() (+1 more)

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
Cohesion: 0.10
Nodes (15): {closure#1}(), {closure#10}(), {closure#12}(), {closure#14}(), {closure#15}(), {closure#21}(), {closure#22}(), {closure#3}() (+7 more)

### Community 117 - "do_action"
Cohesion: 0.28
Nodes (5): {closure#1}(), RemoteEventsTest, {closure#12}(), {closure#46}(), do_action()

### Community 118 - "Sitepulse_Settings"
Cohesion: 0.10
Nodes (5): Sitepulse_Settings, SettingsTest, _get_cron_array(), remove_action(), remove_filter()

### Community 120 - "appserver"
Cohesion: 0.08
Nodes (25): build_as_root, overrides, ssl, type, via, webroot, xdebug, database (+17 more)

### Community 121 - ".enqueue_styles_and_scripts"
Cohesion: 0.19
Nodes (11): add_query_arg(), admin_url(), esc_url_raw(), home_url(), remove_query_arg(), rest_url(), wp_create_nonce(), wp_enqueue_script() (+3 more)

### Community 136 - "VersionBumpTest"
Cohesion: 0.06
Nodes (11): sitepulse_read_php_coverage(), sitepulse_apply_version_bump(), sitepulse_next_version(), sitepulse_plan_version_bump(), sitepulse_version_locations(), CoverageGateTest, {closure#1}(), {closure#2}() (+3 more)

### Community 139 - "Sitepulse_Test_Backups"
Cohesion: 0.11
Nodes (6): Sitepulse_Test_Backups, Sitepulse_Test_Backwpup_Destination, Updraft_Restorer, Updraft_Restorer_Skin, UpdraftPlus, UpdraftPlus_Backup_History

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

### Community 149 - "Sitepulse_Admin_Access"
Cohesion: 0.05
Nodes (5): Sitepulse_Admin_Access, AdminAccessTest, EasyModeSaveQueriesTest, {closure#1}(), EasyModeTest

### Community 150 - "PresentationWordPress.php"
Cohesion: 0.08
Nodes (17): {closure#2}(), {closure#3}(), date_i18n(), do_settings_sections(), get_locale(), get_permalink(), get_the_title(), load_textdomain() (+9 more)

### Community 152 - "onboarding.test.cjs"
Cohesion: 0.22
Nodes (8): analysisI18n, analysisServer(), assert, globals(), i18n, report, setup(), test

### Community 157 - "Sitepulse_Backend"
Cohesion: 0.14
Nodes (3): Sitepulse_Backend, BackendCoverageTest, remove_all_actions()

### Community 159 - "browser"
Cohesion: 0.12
Nodes (18): assert, page(), settle(), test, assert, localization, setup(), test (+10 more)

### Community 160 - "backend.test.cjs"
Cohesion: 0.24
Nodes (8): assert, autoloadResponse, loadOptions(), memoryResponse, setup(), test, jsonResponse(), server()

### Community 164 - "WP_Error"
Cohesion: 0.09
Nodes (36): sitepulse_check_ai_diagnostic_status_api(), sitepulse_check_memory(), sitepulse_check_vulnerabilities_api(), sitepulse_collect_plugin_data(), sitepulse_complete_onboarding(), sitepulse_dismiss_blocking_note(), sitepulse_dismiss_getting_started(), sitepulse_dismiss_onboarding() (+28 more)

### Community 165 - "Sitepulse_Remote_Management"
Cohesion: 0.10
Nodes (6): Sitepulse_Remote_Client, Sitepulse_Remote_Management, fastcgi_finish_request(), is_wp_error(), wp_generate_uuid4(), wp_remote_retrieve_header()

### Community 166 - "coverage.cjs"
Cohesion: 0.12
Nodes (12): assert, fs, jquery, { JSDOM, VirtualConsole }, path, coverage, { createCoverageMap }, { createInstrumenter } (+4 more)

### Community 167 - "browser.cjs"
Cohesion: 0.16
Nodes (9): assert, test, assert, test, assert, test, assert, easyGlobals (+1 more)

### Community 168 - "get_transient"
Cohesion: 0.13
Nodes (7): CronTest, has_action(), has_filter(), sitepulse_test_callback_id(), wp_get_scheduled_event(), wp_get_schedules(), wp_schedule_event()

### Community 169 - ".reset"
Cohesion: 0.17
Nodes (3): {closure#1}(), {closure#2}(), HarnessIsolationTest

### Community 172 - "remaining-browser-behavior.test.cjs"
Cohesion: 0.33
Nodes (4): assert, backend(), memory, test

### Community 173 - "js-coverage.cjs"
Cohesion: 0.13
Nodes (13): context, coverage, { createContext }, { createCoverageMap }, destination, directory, fs, path (+5 more)

### Community 174 - "get_option"
Cohesion: 0.10
Nodes (7): ApiServiceTest, {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), sitepulse_test_recent_stat(), get_option()

### Community 176 - "Automated tests"
Cohesion: 0.17
Nodes (10): JavaScript, PHP, Regression fixes, Automated tests, JavaScript coverage, Limits and maintenance, PHP coverage, Run (+2 more)

### Community 179 - "TemplateRenderingTest"
Cohesion: 0.13
Nodes (3): add_settings_section(), {closure#1}(), TemplateRenderingTest

### Community 182 - "WordPress.php"
Cohesion: 0.06
Nodes (51): add_menu_page(), add_option(), add_submenu_page(), delete_metadata(), delete_user_meta(), did_action(), doing_action(), esc_html() (+43 more)

### Community 184 - "detectOverflow"
Cohesion: 0.24
Nodes (13): getClientRectFromMixedType(), getClippingRect(), getCompositeRect(), getDocumentElement(), getDocumentRect(), getHTMLElementScroll(), getInnerBoundingClientRect(), getNodeScroll() (+5 more)

### Community 185 - "Sitepulse_Plugin"
Cohesion: 0.15
Nodes (6): Browser assets in assets/, class/ components, Prebuilt Assets, Sitepulse_Plugin, PHP views in templates/, Translations in languages/

### Community 187 - "package.json"
Cohesion: 0.13
Nodes (19): description, devDependencies, istanbul-lib-coverage@^3.2.2, istanbul-lib-instrument@^6.0.3, istanbul-lib-report@^3.0.1, istanbul-reports@^3.2.0, jquery@3.7.1, jsdom@26.1.0 (+11 more)

### Community 191 - "page-analysis.test.cjs"
Cohesion: 0.22
Nodes (5): assert, data, i18n, setup(), test

### Community 196 - "CLAUDE.md"
Cohesion: 0.40
Nodes (3): Commands, Repo workflow, Testing notes

### Community 200 - "Dashboard (portal) endpoints"
Cohesion: 0.05
Nodes (38): API → site, Backup commands, Backup preset format, Backup warnings, Commands, Connecting a site to an account, Dashboard (portal) endpoints, Development (+30 more)

### Community 203 - "add_action"
Cohesion: 0.10
Nodes (11): Architecture, Sitepulse_Loader, {closure#4}(), {closure#5}(), {closure#7}(), {closure#8}(), {closure#6}(), {closure#10}() (+3 more)

### Community 204 - "AI Diagnostics"
Cohesion: 0.40
Nodes (5): AI Diagnostic Reports, AI Diagnostics, api.sitepulse.me, Google PageSpeed Integration, Google PageSpeed Insights

### Community 207 - "sitepulse_test_site_pages"
Cohesion: 0.33
Nodes (5): {closure#1}(), {closure#3}(), {closure#29}(), {closure#56}(), sitepulse_test_site_pages()

### Community 217 - "Sitepulse_Plugin"
Cohesion: 0.22
Nodes (3): Sitepulse_Plugin, PluginAdditionalBehaviorTest, is_admin()

### Community 219 - "Installation"
Cohesion: 0.67
Nodes (3): Installation, Option 1 — WordPress Playground (no install), Option 2 — Standard install

### Community 220 - "Sitepulse_CurLoader"
Cohesion: 0.11
Nodes (4): Sitepulse_CurLoader, {closure#1}(), {closure#2}(), wp_debug_backtrace_summary()

### Community 221 - "Sitepulse_Test_Upgrader"
Cohesion: 0.14
Nodes (11): Automatic_Upgrader_Skin, BackWPup_JobTypes, {closure#2}(), Core_Upgrader, Plugin_Upgrader, Sitepulse_Test_Updraft_Admin, Sitepulse_Test_Upgrader, Sitepulse_Test_Upgrades (+3 more)

### Community 222 - "preventOverflow"
Cohesion: 0.15
Nodes (23): arrow(), computeAutoPlacement(), computeOffsets(), computeStyles(), detectOverflow(), distanceAndSkiddingToXY(), expandToHashMap(), flip() (+15 more)

### Community 225 - ".restore"
Cohesion: 0.40
Nodes (4): wp_clean_plugins_cache(), wp_clean_themes_cache(), wp_update_plugins(), wp_update_themes()

### Community 226 - ".backwpup_configure"
Cohesion: 0.19
Nodes (3): BackWPup, BackWPup_Cron, BackWPup_Option

### Community 228 - "BaseComponent"
Cohesion: 0.12
Nodes (3): Alert, BaseComponent, Button

### Community 231 - "Sitepulse_Test_Case"
Cohesion: 0.21
Nodes (3): HttpOriginTest, Sitepulse_Test_Case, TemplateTest

### Community 232 - "pi"
Cohesion: 0.09
Nodes (6): ci(), je(), li(), si(), Ie, pi

### Community 235 - "Sitepulse_Remote_Updates"
Cohesion: 0.12
Nodes (6): {closure#1}(), Sitepulse_Remote_Updates, {closure#1}(), {closure#2}(), disk_free_space(), get_theme_root()

### Community 236 - "sitepulse_sanitize_param"
Cohesion: 0.50
Nodes (3): sitepulse_sanitize_param(), absint(), wp_kses_post()

### Community 238 - "Backdrop"
Cohesion: 0.26
Nodes (5): Backdrop, execute(), executeAfterTransition(), getTransitionDurationFromElement(), triggerTransitionEnd()

### Community 242 - "Sitepulse_Cron_Fallback"
Cohesion: 0.11
Nodes (6): Sitepulse_Cron_Fallback, Sitepulse_Cron_Manager, {closure#1}(), {closure#2}(), {closure#3}(), ActionScheduler_Store

### Community 245 - "get_transient"
Cohesion: 0.21
Nodes (3): CronCoverageTest, get_transient(), set_transient()

### Community 247 - "popperGenerator"
Cohesion: 0.20
Nodes (9): areValidElements(), debounce(), effect(), mergeByName(), order(), sort(), orderModifiers(), popperGenerator() (+1 more)

### Community 255 - "RemoteConnectionTest.php"
Cohesion: 0.17
Nodes (6): {closure#1}(), {closure#5}(), {closure#6}(), {closure#7}(), wp_clear_scheduled_hook(), wp_unschedule_event()

### Community 256 - "scripts"
Cohesion: 0.40
Nodes (5): scripts, coverage:js, test, test:coverage, test:js

## Knowledge Gaps
- **37 isolated node(s):** `Heartbeat Waveform`, `SitePulse`, `Status Indicator Dots`, `Pulse Waveform`, `WordPress` (+32 more)
  These have ≤1 connection - possible missing edges or undocumented components. (Counts symbols only; 1352 node(s) total have ≤1 connection when file, concept and rationale nodes are included.)
- **141 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `Sitepulse_Test_Case` connect `Sitepulse_Test_Case` to `Sitepulse_Error_Handler`, `Sitepulse_Onboarding`, `.response`, `RemoteBackupCommandsTest`, `Sitepulse_Frontend`, `RemoteUpdatesTest`, `RemoteRecoveryTest`, `CoreAdditionalBehaviorTest`, `.send_website_data`, `Sitepulse_Getting_Started`, `RemoteApiMockTest`, `RemoteClientTest`, `apply_filters`, `PopulatedTemplateTest`, `Sitepulse_Page_Analysis`, `RestApiTest`, `RestCoverageTest`, `AutoloadRestApiTest`, `RemoteBackupsTest`, `ErrorHandlerVariantsTest`, `PluginTest`, `RemoteManagementTest`, `do_action`, `Sitepulse_Settings`, `VersionBumpTest`, `Sitepulse_CurLoader`, `RemoteConnectionTest`, `Sitepulse_Admin_Access`, `StoredDataRobustnessTest`, `Sitepulse_Remote_Activity`, `BackendTest`, `Sitepulse_Backend`, `ErrorHandlerTest`, `LifecycleTest`, `get_transient`, `.reset`, `DiagnosticTemplateCoverageTest`, `get_option`, `TemplateRenderingTest`, `.is_paused`, `Sitepulse_Page_Tracker`, `OptionalViewIntegrationTest`, `StoredDataWritePathsTest`, `RecentDashboardTest`, `RemoteInventoryTest`, `CoreVariantsTest`, `Sitepulse_Plugin_Profiler`, `ApiVariantsTest`, `RemoteVariantsTest`, `.setUp`, `Sitepulse_Plugin`, `get_transient`, `PetAssistantTemplateTest`, `RecentActivityTest`, `ActionSchedulerTest`, `DirectAccessTemplateTest`?**
  _High betweenness centrality (0.071) - this node is a cross-community bridge._
- **Are the 305 inferred relationships involving `update_option()` (e.g. with `.save()` and `.make_api_request()`) actually correct?**
  _`update_option()` has 305 INFERRED edges - model-reasoned connections that need verification._
- **What connects `Heartbeat Waveform`, `SitePulse`, `Status Indicator Dots` to the rest of the system?**
  _37 weakly-connected nodes found - possible documentation gaps or missing edges._
- **Should `bootstrap.esm.js` be split into smaller, more focused modules?**
  _Cohesion score 0.032432432432432434 - nodes in this community are weakly interconnected._
- **Why does `update_option()` connect `update_option` to `Sitepulse_Error_Handler`, `Sitepulse_Onboarding`, `.response`, `Sitepulse_Remote_Backups`, `RemoteUpdatesTest.php`, `RemoteBackupCommandsTest`, `RemoteRecoveryTest.php`, `Sitepulse_Frontend`, `RemoteUpdatesTest`, `RemoteRecoveryTest`, `CoreAdditionalBehaviorTest`, `.send_website_data`, `.run_job`, `Sitepulse_Getting_Started`, `RemoteApiMockTest`, `apply_filters`, `PopulatedTemplateTest`, `.time`, `Sitepulse_Page_Analysis`, `plugin_basename`, `RestApiTest`, `RestCoverageTest`, `RemoteBackupsTest`, `RemoteManagementTest`, `Sitepulse_Remote_Recovery`, `.updraftplus`, `do_action`, `Sitepulse_Settings`, `Sitepulse_CurLoader`, `Sitepulse_Test_Backups`, `RemoteConnectionTest`, `Sitepulse_Admin_Access`, `PresentationWordPress.php`, `StoredDataRobustnessTest`, `Sitepulse_Remote_Activity`, `WP_Error`, `Sitepulse_Remote_Management`, `get_transient`, `.reset`, `get_option`, `.test_plugins_update_one_at_a_time_after_a_healthy_baseline`, `TemplateRenderingTest`, `.is_paused`, `WordPress.php`, `Sitepulse_Page_Tracker`, `.getInstance`, `StoredDataWritePathsTest`, `add_action`, `Sitepulse_Plugin_Profiler`, `.setUp`, `.schedule_status_check`, `Sitepulse_CurLoader`, `Sitepulse_Remote_Updates`, `get_transient`, `RecentActivityTest`, `.backwpup_backup_now`?**
  _High betweenness centrality (0.053) - this node is a cross-community bridge._
- **Are the 217 inferred relationships involving `get_option()` (e.g. with `.stored()` and `.check_ai_diagnostic_status()`) actually correct?**
  _`get_option()` has 217 INFERRED edges - model-reasoned connections that need verification._
- **Should `bootstrap.bundle.min.js` be split into smaller, more focused modules?**
  _Cohesion score 0.09155844155844156 - nodes in this community are weakly interconnected._