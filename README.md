# Lenarys Analytics

![Moodle™ compatibility](https://img.shields.io/badge/Moodle%E2%84%A2-5.0%E2%80%935.3-orange)
[![Moodle Plugin CI](https://github.com/len-arys/moodle-local_la/actions/workflows/ci.yml/badge.svg)](https://github.com/len-arys/moodle-local_la/actions/workflows/ci.yml)
[![License: GPL v3 or later](https://img.shields.io/github/license/len-arys/moodle-local_la)](LICENSE)

Lenarys Analytics is a local plugin for the Moodle™ software platform that builds, manages, and delivers report-based analytics. Its Moodle component name is `local_la`; the `la` suffix represents **Lenarys**.

The word Moodle and associated Moodle logos are trademarks or registered trademarks of Moodle Pty Ltd or its related affiliates. Lenarys Analytics is independently developed and is not affiliated with or endorsed by Moodle Pty Ltd.

The plugin provides a report and app library, controlled report audiences, scheduled exports, audit logs, optional learning-time tracking, calendar drilldowns, and AI-assisted report generation through Moodle's AI subsystem.

## Features

- Install and manage reports and dashboard-style apps from the Lenarys Marketplace.
- Review report definitions, SQL validation results, columns, widgets, and preview data before installation.
- Control report visibility with user, role, and all-user audience rules.
- Deliver report exports in the Moodle data formats enabled on the site, using one-time or recurring schedules.
- Review report access and audit activity.
- Track learning time and visits by course, activity, and user when tracking is enabled.
- Generate and edit report definitions with a configured Moodle AI provider.

## Requirements

- This `MOODLE_402_STABLE` branch is for Moodle 4.2.11 or later in the Moodle 4.2 release line.
- A PHP version supported by the installed Moodle release, with the Sodium extension enabled.
- Moodle cron configured and running for scheduled report delivery.
- No additional Moodle plugins are required.

AI-assisted report generation is available on Moodle 4.5 or later and requires a configured Moodle AI provider with the **Generate text** action enabled.

## Moodle version compatibility

Moodle releases are supported in separate plugin branches because the required Moodle APIs differ between release lines. Install the package that matches the Moodle version running on the site:

| Moodle release line | Minimum Moodle version | Plugin branch |
| --- | --- | --- |
| Moodle 5.0–5.3 | Moodle 5.0 | `main` |
| Moodle 4.5 | Moodle 4.5 | `MOODLE_405_STABLE` |
| Moodle 4.3 | Moodle 4.3.12 | `MOODLE_403_STABLE` |
| Moodle 4.2 | Moodle 4.2.11 | `MOODLE_402_STABLE` |
| Moodle 4.0 | Moodle 4.0.12 | `MOODLE_400_STABLE` |

The `main` branch targets Moodle 5.0 through 5.3. Moodle 4.5 sites must use `MOODLE_405_STABLE`. Do not install `main` or a package from another Moodle release branch on an older site. Moodle versions not listed in the table are not currently supported.

Moodle Marketplace installations should use the plugin release explicitly marked as compatible with the site's Moodle version. When installing from source control, check out the matching `MOODLE_*_STABLE` branch before creating or installing the ZIP package.

## Installation

- [Download from Moodle Marketplace](https://marketplace.moodle.com/plugins/4002)
- [View the source code on GitHub](https://github.com/len-arys/moodle-local_la)

### From a ZIP package

Select **Free** in Moodle Marketplace to download the plugin. New installations activate the included Free license locally.

1. Confirm that the package supports the site's Moodle version using the compatibility table above.
2. In Moodle, go to **Site administration > Plugins > Install plugins**.
3. Upload the plugin ZIP package and select **Local plugin** if Moodle asks for the plugin type.
4. Complete the validation and installation steps.

### Manual installation

1. Check out or download the branch matching the site's Moodle version.
2. Extract the plugin into `<moodle-root>/local/la`.
3. Go to **Site administration > Notifications**, or run:

   ```bash
   php admin/cli/upgrade.php
   ```

4. Complete the installation prompts.

## Initial configuration

Go to **Site administration > Plugins > Local plugins > Lenarys Analytics** and:

1. Select the administrator responsible for billing and Lenarys Marketplace access.
2. Choose a **License source**.
   - **Local** is the default and uses the included `default-license.json` for the permanent Free plan. To use a different license, replace the file and save changes.
   - **API** checks your license online with Lenarys.
3. Enable learning-time tracking only if it is appropriate for the site's privacy policy.
4. Review report audiences and the users who hold management access.
5. Confirm that Moodle cron and outbound email are working before enabling scheduled deliveries.

To register Free online, select **API**, leave the license key empty, save changes, and open **Preferences > General**. Switching sources keeps the original trial deadline.

## Capabilities and access

- `local/la:manage` allows report management. It is granted by default to managers.

Report audiences control access to individual reports. Lenarys Marketplace, billing, audience administration, access review, and audit functions are restricted to users with management access or to the configured billing administrator.

Scheduled reports are sent only to eligible, email-enabled audience members. An **All users** scheduled audience is limited to 100 eligible recipients by default.

## Licensing and external services

**Free** includes nine basic reports and the LMS Overview app with no expiration. After the 30-day trial, Calendar and Drilldown remain available and show a license reminder each time you open them. The trial starts on first activation and respects any earlier end date supplied by the license. API and Local share the same deadline. Switching sources or replacing the file cannot restart the trial.

After the trial, the plugin uses the included reports and app automatically. Your selected source and API key stay in place.

Moodle requires a signed `ed25519-v2` license for API checks and Local files, including `default-license.json`. Custom licenses are tied to the Moodle site URL. Request a new file before upgrading if your custom license uses an older format. The upgrade keeps custom uploads, updates the original Free file and clears old license data. For API access, open **Preferences > General** to refresh the license.

Core and Pro are paid plans purchased and managed through [Moodle Marketplace](https://marketplace.moodle.com/plugins/4002). Users can purchase before installing or after trying Free. Stripe notifies the Lenarys API of the purchase. The API creates the paid license and emails it to the buyer.

With **License source** set to **API**, anyone with `moodle/site:config` can enter or replace the 64-character license key and select **Save changes**. Changing the key stops access under the previous key. The Billing Admin can then open **Preferences > General** to verify the new key. The API binds the paid license to the site and replaces an eligible Free Trial.

**Preferences > Billing** provides Marketplace and support links only. It does not save licenses or call the API.

HTTP **401** means the license is invalid or a paid key is required. HTTP **409** means the license is already bound to another site. Failed checks retain the saved key for retry and clear cached access. Reopen **Preferences > General** to retry.

The next payment date is for display only. An active paid license remains usable until its access cutoff, if supplied. An offline file cannot reflect a later cancellation until it is replaced.

The plugin does not provide Checkout or Customer Portal actions or use the website's pricing-feed endpoint. Update availability comes from the nested `plugin` object and requires a newer published version.

With **License source** set to **API**, the plugin sends license and Marketplace requests to the address set by `apiurl` in `local/la/config.php`. These requests can include:

- the license key;
- the Moodle site URL;
- the Moodle and plugin versions;
- the identifier of an installed report or app.

The Lenarys API is not sent Moodle user records, course content, report result rows, scheduled report attachments, or learning-time records.

AI-assisted report generation is separate from the Lenarys API. When an administrator uses it, the request is processed by the Moodle AI provider configured for the site. The provider may receive the administrator's prompt, selected report definitions and SQL, and selected Moodle table and column names. Administrators should review the privacy and data-processing terms of their chosen AI provider and avoid entering unnecessary personal data in prompts.

## Privacy

Depending on the features used, the plugin stores:

- report preferences and direct audience assignments;
- schedule configuration and delivery state;
- audit entries, including user and IP information;
- AI prompts, report context, responses, and generated definitions; and
- learning-time and visit aggregates, including page identifiers and browser metadata, when tracking is enabled.

Learning-time tracking is disabled by default. The plugin implements Moodle's Privacy API for discovery, export, and deletion of plugin-owned personal data. Scheduled exports may contain personal data selected by the report definition and are delivered through the site's configured Moodle email service.

## Support

- [Documentation and support](https://lenarys.com/support)
- [Report a bug or request a feature](https://github.com/len-arys/moodle-local_la/issues)
- Email: support@lenarys.com

When reporting an issue, include the Moodle version, plugin version, database type, relevant debugging output, and steps to reproduce. Do not include license keys or personal data.

## License

This plugin is licensed under the [GNU GPL v3 or later](LICENSE).
