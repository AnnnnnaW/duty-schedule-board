=== Duty Schedule Board ===
Contributors: annaarakawa
Tags: schedule, calendar, staff, roster, shift
Requires at least: 5.8
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 2.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Fill in who is on duty each day on a monthly calendar, then show today's names — or the whole month — with a shortcode.

== Description ==

Duty Schedule Board answers one question for your visitors: **who is here today?**

Add the people who can be on duty, fill in a monthly calendar in the admin, and drop a shortcode on your site. It was built for a clinic ("which doctor is in this morning?") but nothing in it is medical: the wording for people, categories and time slots is yours to set, so it works just as well for shops, schools, salons, garages and support desks.

**What you get**

* A monthly calendar editor — pick people from a dropdown, no typing names over and over
* Several people per slot, in the order you add them
* Two slots a day (AM / PM) or a single all-day slot — your choice
* A "Closed" flag per slot for days off
* An optional note per slot ("by appointment", "from 10:00")
* Fill a whole weekday in one click, or copy last month onto this one
* `[duty_today]` for today, `[duty_calendar]` for the whole month
* Three ready-made layouts for today, all overridable from your theme

**Shortcodes**

`[duty_today]` — today, one row per slot
`[duty_today template="inline"]` — one line, good for a header bar
`[duty_today template="single"]` — no AM/PM split, everyone listed once
`[duty_calendar]` — the month as a calendar, with navigation
`[duty_calendar month="2026-09" nav="no"]` — one fixed month

**Making it yours**

Every label — the word for a person, for a category, for each time slot, the "closed" text — is editable on the settings screen. Templates can be copied into your theme under `duty-schedule-board/` and edited there; plugin updates will not touch them. The bundled CSS can be switched off entirely.

**Developers**

Filters: `dutysched_settings`, `dutysched_capability`, `dutysched_staff_display_name`, `dutysched_today_args`, `dutysched_calendar_args`, `dutysched_locate_template`, `dutysched_enqueue_front_style`.

== Installation ==

1. Upload the plugin through Plugins > Add New > Upload Plugin, or copy the folder to `wp-content/plugins/`.
2. Activate it. A table for the schedule is created automatically.
3. Go to **Duty Schedule > Staff** and add the people who can be on duty.
4. Go to **Duty Schedule > Calendar**, fill in the month and save.
5. Paste `[duty_today]` into a page.

== Frequently Asked Questions ==

= Can more than one person be on the same slot? =

Yes, as many as you like. They appear in the order you add them, separated by a character you can change in the settings.

= We do not split the day into morning and afternoon. =

Set "Slots per day" to "One slot per day" on the settings screen. You can also keep the two slots and use `[duty_today template="single"]` if only the front-end display should be merged.

= Can I change the wording from "Staff"? =

Yes. The settings screen has fields for the word used for a person, for a category, for each slot, and for the closed / empty text.

= How do I restyle the output? =

Copy any file from the plugin's `templates/` folder into your theme under `duty-schedule-board/` and edit it there. Or switch off the bundled CSS on the settings screen and write your own against the `.dsb-` classes.

= Who can edit the schedule? =

Users who can edit other people's posts (editors and administrators). Change it with the `dutysched_capability` filter.

= What happens to my data if I delete the plugin? =

It is removed. To keep it, add `define( 'DUTYSCHED_KEEP_DATA_ON_UNINSTALL', true );` to `wp-config.php` before deleting.

= I was using Clinic Schedule 1.x. =

Activating this plugin copies your doctors and your saved months across automatically. The old data is left untouched, and `[today_doctors]` keeps working as an alias of `[duty_today]`.

== Screenshots ==

1. The monthly editor: pick people per slot, mark closed days, fill a whole weekday at once.
2. Today's duty on the front end.
3. The monthly calendar on the front end.
4. Settings: slot mode and all the wording.

== Changelog ==

= 2.1.0 =
* New: optional self-hosted updates from GitHub Releases, so sites you install this on can update from the Plugins screen. Off unless `DUTYSCHED_UPDATE_REPO` is defined.
* New: an Updates panel on the settings screen showing the installed and latest versions, with a "Check now" button.
* Added a build script and a GitHub Actions workflow that publishes the release zip.

= 2.0.0 =
* Renamed from Clinic Schedule to Duty Schedule Board and made the wording configurable, so it fits any business, not just clinics.
* New: `[duty_calendar]` shows a whole month on the front end.
* New: single-slot (all-day) mode, and a `single` template that merges AM/PM.
* New: settings screen for slot mode, labels, front-end defaults and CSS loading.
* New: templates can be overridden from the theme.
* Full internationalisation with a bundled Japanese translation.
* All prefixes changed to `dutysched_` / `Duty_Sched_` / `.dsb-` to avoid collisions.
* Data from Clinic Schedule 1.x is imported automatically.

= 1.1.0 =
* Multiple people per slot.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 2.1.0 =
Adds optional updates from GitHub Releases. Nothing changes unless you define DUTYSCHED_UPDATE_REPO.

= 2.0.0 =
Renames every prefix and CSS class. If you styled the output with the old `.cs-` classes, update them to `.dsb-`. Existing data is imported automatically.
