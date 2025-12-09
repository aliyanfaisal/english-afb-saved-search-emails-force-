# Modified Saved Search Emails Force Sender (ENGLISH)

A WordPress plugin that strengthens the Houzez theme’s saved-search email system. It sends daily emails to users with properties that match their saved search filters within a rolling 24‑hour window, prevents duplicates, and renders emails with inline styles for better compatibility (especially Gmail).

## Features
- Daily emails for matching properties in the last 24 hours
- Configurable cron time via Settings → Fix Houzez
- Manual admin trigger and public trigger endpoint
- Per‑recipient email logs with property links and matched filter badges
- Inline‑styled email content for broad email client compatibility
- WPML‑compatible subject/message strings

## Requirements
- WordPress
- Houzez theme active with saved search enabled
- WP‑Cron enabled and functioning

## Installation
- Upload the plugin folder to `wp-content/plugins`
- Activate `Modified Saved Search Emails Force Sender (ENGLISH)` from Plugins

## Configuration
- Navigate to `Settings → Fix Houzez`
- Set `Daily Email Time` to your preferred HH:MM (24‑hour) local server time
- Review `Cron Status` (Next Scheduled, Last Sent, Scheduled Time)
- Use `Manual Actions` → `Send Emails Now` when needed
- Review `Email Recipients & Properties` logs; `Clear Email Logs` to reset

## How It Works
- Schedules and runs the `fix_houzez_send_saved_search_emails` hook daily
- Uses a 24‑hour rolling `date_query` window and stores a guard (`fix_houzez__last_date_query`) to prevent duplicate sends within the same hour
- Reads saved searches from the Houzez table, decodes their stored filters, normalizes them, and only proceeds when meaningful filters exist
- Composes email content and sends using Houzez’s filters, with an override that applies inline styles and records logs

Key references:
- Main 24‑hour logic: `afb-saved-search-emails-force.php:127`–`185`
- Saved searches processing: `SavedSearchMatcher.php:92`–`236`
- Email composer: `afb-saved-search-emails-force.php:202`–`350`
- Email sender + inline styles + logs: `afb-saved-search-emails-force.php:360`–`586`
- Admin settings page: `AdminInterface.php:17`–`60`, action links: `AdminInterface.php:252`–`260`
- Cron manager: `CronManager.php:39`–`49` and `CronManager.php:80`–`99`
- Alternate cron/public trigger handler: `cron-handler.php:57`–`81`, `cron-handler.php:154`–`206`

## Endpoints
- Public forced run (once per day):
  - `https://your-site/?run_forced_mails`
- Test a specific property email:
  - `https://your-site/?run_forced_mails_test=email@example.com&property_id=123`

Responses include success/failure text for quick validation. The public forced run respects a once‑per‑day guard to avoid multiple executions.

## Email Template
- Builds listing cards with price, address, beds/baths, area, and type
- Adds an unsubscribe hint pointing to `home_url('/unsubscribe/')`
- Respects Houzez options: header/footer enablement, logo, colors, footer content, social icons/links
- Applies inline styles for improved rendering across clients

## Logs
- Keeps a rolling history (last 100) of send attempts in the `fix_houzez_email_logs` option
- Shows last 20 entries on `Settings → Fix Houzez` with property links and matched filter badges

## Troubleshooting
- Ensure `WP‑Cron` runs reliably (no blockers on your host)
- Verify Houzez saved search feature is enabled and users have saved searches
- Check `Settings → Fix Houzez` for `Next Scheduled` and `Last Sent`
- Use the public/test endpoints to validate template and schedule
- Review PHP error logs for messages prefixed with `Fix Houzez`

## Version
- 10.0

## Credits
- Author: Aliyan Faisal
