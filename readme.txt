=== Duty Schedule Board ===
Contributors: annaarakawa
Tags: schedule, calendar, staff, roster, shift
Requires at least: 5.8
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 2.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Fill in who is on duty each day on a monthly calendar, then show today's names — or the whole month — with a shortcode.

== Description ==

Duty Schedule Board answers one question for your visitors: **who is here today?**

Add the people who can be on duty, fill in a monthly calendar in the admin, and drop a shortcode on your site. It was built for a clinic ("which doctor is in this morning?") but nothing in it is medical: the wording for people, categories and time slots is yours to set, so it works just as well for shops, schools, salons, garages and support desks.

**What you get**

* A month view where you click a day to change it — pick people from a dropdown, no typing names over and over
* Several people per slot, in the order you add them
* Two slots a day (AM / PM) or a single all-day slot — your choice
* A "Closed" flag per slot for days off
* An optional note per slot ("by appointment", "from 10:00")
* Repeating entries: every week, every other week, every 3 or 4 weeks, or chosen weeks of the month (1st, 3rd, last…), until a date or with no end — future months fill themselves
* One-day changes that win over the repeating entries, and can be undone
* Several calendars (one per branch or counter), with people shared between them
* Change a repeating entry from a chosen date on, so past months keep showing who was really on duty
* Copy last month onto this one
* `[duty_today]` for today, `[duty_calendar]` for the whole month
* Three ready-made layouts for today, all overridable from your theme

**Shortcodes**

`[duty_today]` — today, one row per slot
`[duty_today template="inline"]` — one line, good for a header bar
`[duty_today template="single"]` — no AM/PM split, everyone listed once
`[duty_calendar]` — the month as a calendar, with navigation
`[duty_calendar month="2026-09" nav="no"]` — one fixed month
`[duty_calendar calendar="downtown"]` — another calendar (works on both shortcodes)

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

= 2.2.0 =
* New: several calendars. Add one per branch or counter under Duty Schedule > Calendars and pick one with `calendar="slug"` on either shortcode. Existing entries move to the first calendar automatically and existing shortcodes keep working.
* New: repeating entries — every week, every other week, every 3 or 4 weeks, or chosen weeks of the month — until an end date or with no end. Dates are worked out on display, so nothing has to be prepared each month.
* Days edited on the calendar become one-day changes that win over the repeating entries; "Go back to repeating" drops them.
* Editing a repeating entry asks from when the change applies; "Stop from this date" ends it without touching earlier days.
* The month editor now shows the month read-only; click a day to edit and save just that day. On phones the month is a list of days.
* Removed "Fill a weekday": repeating entries do that job without freezing the days.
* Each calendar's month navigation is independent (`dutysched_month_{slug}`).
* Visitors can browse this month and next only (`months_ahead="1"` by default); the admin month view goes from last month to 12 months ahead (filter `dutysched_admin_month_range`).
* Days set by hand always win: adding or changing a repeating entry never removes them.
* Repeating entries show in both slot modes (AM/PM and one slot a day), so switching the mode never hides them.
* The repeating-entry list shows how many upcoming days were changed by hand.
* The default calendar cannot be deleted (shortcodes without calendar="" would silently switch to another one).
* Fixed: a non-numeric weekday was treated as Sunday; a form for a deleted calendar could write into the default one; a site title with "&" showed as "&amp;"; several CSS classes in class="" were merged into one.
* A month appears on the site only once published (per calendar; "Publish this month on the site" on the calendar screen). Next month stays hidden until then; a month that starts unpublished shows "The schedule for this month is being prepared." instead (wording editable, or pending_text=""), and the dashboard warns about it. Sites updating from 2.1 get the current month published automatically. Can be switched off in the settings.
* Categories can have a colour. Names are shown in a pale bubble of that colour, side by side (or, as a setting, with a band on the left, one per line), with a legend below the calendar (or above). A person in several categories picks which one colours them. Shortcode attributes `name_style` and `legend_position`.
* A person can have a profile page URL; the name on the site then links to it.
* Weekdays screen (per calendar): consultation hours of each slot and a cell colour per weekday, set once. Hours appear under the weekday names (on phones, under each slot); a single day can get another colour, or none, from its dialog.
* Weekdays screen: close a weekday every week, set the hours of each slot and a cell colour per weekday.
* A person can have their own hours per calendar, weekday and slot, shown under their name.
* A note per month (e.g. holiday closures), shown under that month's calendar.
* "Print" on the admin month view: the month as on the site, on one A4 landscape page (shrunk to fit when a month is long; today is not highlighted).
* People are always listed in the staff order (the Order field), also on days entered by hand.
* Text-size buttons (S / M / L) on the month calendar; the choice is remembered on the visitor's device. Default size and whether the buttons show are settings.
* A day with people in the morning only shows just the morning (no "—" row), by default; `hide_empty="no"` or the setting turns it off.
* Closed days are greyed out (the whole cell when the day is closed, the slot otherwise).
* `[duty_calendar]` lists one person per line, and on phones (600px and narrower) turns into a list of days so names are never squeezed.
* People can be limited to some calendars.
* Theme overrides of `calendar-month.php` should use `$args['anchor']` as the wrapper ID.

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

= 2.2.0 =
Adds several calendars and repeating entries. Existing entries move to the first calendar; shortcodes without calendar="" keep showing it.

= 2.1.0 =
Adds optional updates from GitHub Releases. Nothing changes unless you define DUTYSCHED_UPDATE_REPO.

= 2.0.0 =
Renames every prefix and CSS class. If you styled the output with the old `.cs-` classes, update them to `.dsb-`. Existing data is imported automatically.
