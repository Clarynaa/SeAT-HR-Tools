# SeAT HR Tools

A SeAT 5 plugin for diplomacy, blacklisting and recruitment. The **HR Tools** sidebar shows the sections available to the signed-in user.

## SeAT 5 Docker

Once Packagist indexes the release, add `clarynaa/seat-hr-tools` to the comma-separated `SEAT_PLUGINS` list in your SeAT Docker `.env`. Preserve any other plugins. Run `docker compose up -d --force-recreate front worker scheduler`. The web container runs migrations on startup. Verify with `docker compose exec front php artisan route:list --path=hr`.

### Test directly from GitHub before indexing

For a disposable test stack using the official SeAT 5 Compose configuration with the packages mount enabled, run from the Compose directory. Leave HR Tools out of `SEAT_PLUGINS` when using this method. The development override runs a full Composer update on startup.

```sh
git clone --depth 1 --branch v0.3.0 https://github.com/Clarynaa/SeAT-HR-Tools.git packages/seat-hr-tools
cp -n packages/seat-hr-tools/docker/override.json packages/override.json
docker compose up -d --force-recreate front worker scheduler
# After startup
docker compose exec front php artisan route:list --path=hr
```

If you already have a packages/override.json, merge the autoload and providers entries manually before restarting. When switching to Packagist, remove only this plugin's override entries and recreate the containers.

## Composer install

Use PHP 8.1+ and SeAT 5. Run these commands from the **SeAT application root** as the SeAT application user. For a local checkout, replace the first command with `composer config repositories.hr path /absolute/path/to/SeAT-HR-Tools` and use the checkout's branch in the version constraint.

```sh
composer config repositories.hr vcs https://github.com/Clarynaa/SeAT-HR-Tools.git
composer require clarynaa/seat-hr-tools:0.3.0
php artisan optimize:clear
php artisan migrate
```

Laravel discovers the provider through Composer. For container deployments, include the package and configuration in both the web and scheduler environments.

### Configure the blacklist before using it

1. Create a **new, empty, hidden** SeAT squad called **Blacklist**. Give it no privileged roles.
2. As a SeAT superuser, open **HR Tools → Blacklist → Settings**. Choose the squad by name and select **Save and synchronize**. Only hidden squads are available. A new selection containing users outside the blacklist is rejected.
3. Check that the SeAT scheduler runs regularly. The plugin checks the saved setting every five minutes. You can also run `php artisan hr:sync-blacklist` manually.

**Saving immediately moves all matching accounts into the selected squad and removes their other memberships.** Keep this squad dedicated to the blacklist. Subsequent synchronizations remove any nonmatching users from it. No container restart is needed when changing the selection.

### Upgrading to v0.3.0

Update any pinned version to `0.3.0`. Recreate the official Docker services as described above, or run `php artisan migrate` on a Composer installation. Upgrades from before v0.2.0 add optional author fields to existing notes. The v0.3.0 migration creates two tables for tag definitions and ticket assignments. Existing tickets start without tags. Assign `global.hr_linked_characters` to any additional roles trusted to see linked accounts.

### Upgrading from v0.1.0

Run the normal SeAT migrations (automatic on official Docker web startup). The migration imports the previous `SEAT_HR_BLACKLIST_SQUAD_ID` once if available and pointing to a hidden squad. Verify the selection in **Blacklist → Settings** before removing the old environment variable. If the value was missing or invalid, select a squad to enable blacklist changes and scheduled synchronization. Existing entries are preserved.

## Access

Grant the global permissions through SeAT roles. For squad-based access, attach the role to the appropriate squad, for example the Diplomacy squad. SeAT administrators retain their normal override.

| Permission | Access |
| --- | --- |
| `global.hr_diplomacy` | Manage shared tags and open, annotate, close and reopen diplomacy tickets |
| `global.hr_blacklist_view` | See active entries, reasons, timestamps, actors and removal history |
| `global.hr_blacklist_add` | Add from ESI or, with diplomacy access, from a diplomacy ticket |
| `global.hr_blacklist_remove` | Lift an entry with a reason. Without view access, the entry ID is required |
| `global.hr_recruitment` | Manage ordinary recruitment tickets and notes |
| `global.hr_opsec` | Full recruitment access including OPSEC-only tickets and notes, plus linked characters in HR searches |
| `global.hr_linked_characters` | Show linked characters in sections the user can already search. Does not grant section access |

## Workflow

Search by **exact name** with ESI's public `POST /latest/universe/ids/` endpoint. No character search scope is required. Select the matching pilot, corporation or alliance by type and EVE ID. Pilot results include a portrait, corporation, alliance, birth date and security status when available. Corporations show their logo, alliance and member count. Alliances show their logo. ESI receives the search name and public IDs for profile and affiliation lookups. If a profile request fails, the original result remains selectable.

OPSEC and linked-character viewers see other active characters on a pilot's SeAT account. For groups, they see locally linked pilots whose stored affiliation matches that corporation or alliance. Account links stay local and deleted tokens are excluded. The lookup also filters local records by name. Clear it to see all records.

Open a ticket with a subject and first interaction. New notes and status changes preserve the signed-in user's SeAT ID, name, main character ID and timestamp. Older notes and blacklist actions show the current profile when available. Author names and portraits link to the character sheet in this SeAT instance, subject to normal SeAT permissions. Account IDs stay in the database. Accounts without a character show a plain name or “Unknown user”. In Recruitment, restrict the entire ticket at creation to hide the subject and all interactions, or add an OPSEC note to an ordinary ticket. Closing and reopening reasons on ordinary tickets are visible to basic recruiters.

From Diplomacy, expand **Blacklist**, supply a separate reason and confirm. Blacklist viewers can read this reason, so keep confidential ticket details out of it. The entry retains a reference to the originating ticket. Removing an entry preserves the audit history.

### Diplomacy tags

1. Open **HR Tools → Diplomacy → Manage tags**. Enter a name of up to 40 characters, choose a color and click **Create tag**. Names ignore case and repeated spaces.
2. Select any number of tags when opening a ticket. On an existing ticket, use **Edit tags → Save tags**. Clear every checkbox to remove all tags. Closed tickets can be tagged without reopening them.
3. Click a tag above the list to filter by it, or click a ticket badge to find tickets with the same tag. **All tags** removes the filter and keeps the current name search.

Anyone with Diplomacy access can rename or recolor a shared tag across all tickets. Only unused tags can be deleted. Recruitment tickets have no access to these tags.

### Effect on access

- Adding or lifting an entry immediately reconciles the whole list. A pilot matches any active linked character. Corporations and alliances match SeAT's local character affiliations, including alts. Unlinked entities remain on the list until a matching account appears. The built-in admin account is excluded.
- Every matching account loses all other squad memberships, including hidden ones. SeAT's squad observers handle role changes. A local affiliation change or unlink can change the match on the next sync. Overlapping entries keep the account in Blacklist until the last match ends.
- Former memberships are **not restored**. Review them manually. SeAT automatic squad rules may reassign memberships between syncs. This plugin does not disable login, revoke direct permissions, remove moderator assignments or guarantee continuous exclusion. Review automatic rules and privileged roles separately.

## Tests

From this plugin checkout, install Composer dependencies with SQLite support enabled for PHP and run `composer test`. The test harness uses in-memory SQLite, SeAT squad models and observers, simulated permissions and ESI responses, and Laravel route and Blade compilation. It does not contact ESI or change a SeAT database.
