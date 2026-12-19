# BookStack Google Sheets Integration

Create Google Sheets from inside BookStack and view them full-screen as wiki pages.

## What you get

- A **New Sheet** button in every book and chapter. Click it, name the sheet, and BookStack creates a Google Sheet and a page with the sheet embedded.
- A **full-screen sheet view**, with a floating button to switch between viewing and editing.
- A **three-dot menu** (bottom right) that holds the page actions (Edit, Copy, Move, Revisions, Permissions, Delete, Export, Watch, Favourite), so they don't cover the sheet.
- Each user connects their own Google account once. Sheets are created in that user's Google Drive.

Tested on BookStack v26.09 (linuxserver Docker image).

---

## Before you start

You need:

- A self-hosted BookStack served over **HTTPS**
- Shell access to the server (or the Docker container)
- A Google account

---

## Install

### Step 1: Set up Google (about 10 minutes)

1. Open <https://console.cloud.google.com> and create a new project (any name).
2. Go to **APIs & Services → Library**, search for **Google Drive API** and click **Enable**.
3. Go to **APIs & Services → OAuth consent screen**:
   - Choose **External** and fill in the required basics.
   - Add this scope: `https://www.googleapis.com/auth/drive.file`
   - Set the publishing status to **In production**. If you leave it on "Testing", users get logged out of Google every 7 days.
4. Go to **APIs & Services → Credentials → Create credentials → OAuth client ID**:
   - Application type: **Web application**
   - Authorized redirect URI: `https://YOUR-WIKI-DOMAIN/gsheet/callback`
     (use your real address, exactly like this: `https`, no trailing slash)
   - Leave "Authorized JavaScript origins" empty.
5. Click **Download JSON** on the new client.

### Step 2: Put the Google file on your server

**Docker (linuxserver image):**

```bash
mkdir -p ./bookstack_config/keys
mv ~/Downloads/client_secret_*.json ./bookstack_config/keys/oauth-client.json
docker exec <container> chown -R abc:abc /config/keys
```

(`./bookstack_config` is the folder you mount to `/config`.)

**Standard install:** put the file somewhere outside your web root, for example `/etc/bookstack/oauth-client.json`, make it readable only by your web server user, and update the path inside `gsheets.php`.

### Step 3: Copy the theme

Copy the theme folder from this repository into BookStack as `themes/sheets/`:

- Docker (linuxserver): `./bookstack_config/www/themes/sheets/`
- Standard install: `<BookStack folder>/themes/sheets/`

Then install the Google library inside that folder:

```bash
# Docker
docker exec -it <container> sh -c 'cd /config/www/themes/sheets && composer require google/apiclient'

# Standard install
cd themes/sheets && composer require google/apiclient
```

> Already have a custom theme? Copy the files into it and merge `custom-head.blade.php` by hand instead of replacing yours. Keep these two lines at the top of it, or your *Custom HTML Head Content* setting stops working:
>
> ```
> @inject('headContent', 'BookStack\Theming\CustomHtmlHeadContentProvider')
> {!! $headContent->forWeb() !!}
> ```

### Step 4: Add these settings

In your `.env` file, or the `environment:` section of your Docker compose file:

```
APP_THEME=custom
APP_URL=https://YOUR-WIKI-DOMAIN
ALLOWED_IFRAME_SOURCES=https://docs.google.com
```

With Docker, apply the change with `docker compose up -d`. A plain restart does **not** pick up new environment variables.

### Step 5: Clean up and refresh

- If you used to load the sheet CSS/JS through **Settings → Customization → Custom HTML Head Content**, delete those lines. Otherwise you get duplicate buttons.
- Clear BookStack's cache:

```bash
# Docker
docker exec -u abc <container> php /config/www/artisan view:clear

# Standard install
php artisan view:clear
```

- Hard-refresh your browser (Ctrl+Shift+R).

---

## Using it

1. Open a book or chapter and click **New Sheet** in the right sidebar.
2. The first time, you're sent to Google to approve access. If Google says the app isn't verified, click **Advanced → Go to app**. This is normal for your own self-hosted app.
3. You return to the book. Click **New Sheet** again, type a name and press **Create**.
4. A new page opens with your sheet embedded.

Floating buttons on a sheet page:

| Button | What it does |
|---|---|
| Grid / pencil | Switch the sheet between view and edit mode |
| Gear | Edit the BookStack page (title, text) |
| Three dots | Open the page actions menu |

---

## Good to know

- **Sharing:** sheets are shared as "anyone with the link can edit", so the embed works for everyone, including people without a Google account. Anyone who has a sheet's link can edit it, so treat links as private.
- **Deleting a page does not delete its sheet.** Remove old sheets from your Google Drive yourself.
- **Your files:** `oauth-client.json` and the `tokens` folder next to it give access to the Drive files this app created. Don't share them, and keep them out of backups you publish.
- **Permissions:** only users who are allowed to create pages in a book or chapter see the button.

---

## Troubleshooting

| Problem | Fix |
|---|---|
| No button, and `/gsheet/create` gives a 404 | The theme isn't active. Check `APP_THEME=custom`, and recreate the container if you use Docker. |
| Code text appears at the top of every page | A PHP file in the theme is missing `<?php` as its very first line. |
| The header shows text like `@icon('books')` | Run the cache-clear command from Step 5 as the web user (`-u abc` on Docker). If it persists, delete the files in `storage/framework/views/` and clear again. |
| Custom HTML Head Content stopped working | Add the two lines from the note in Step 3 to the top of `custom-head.blade.php`. |
| Google says `redirect_uri_mismatch` | The redirect URI in Google must be exactly `APP_URL` + `/gsheet/callback`. Check `https` and spelling. |
| Asked to log in to Google again after a week | The consent screen is still in "Testing". Set it to "In production". |
| "Service Accounts do not have storage quota" | You created a service account key. Use the **Web application** OAuth client from Step 1. |
| `Class "Google\Client" not found` | `composer require google/apiclient` was run in the wrong folder. It must run inside `themes/sheets`. |
| `file ... does not exist` | The Google file isn't where `gsheets.php` expects it, or the web user can't read it (Step 2). |
| Embedded sheet is blank | Check `ALLOWED_IFRAME_SOURCES` in Step 4. Some Google Workspace admins also block "anyone with the link" sharing. |
| A 500 error with no details | Look at the last lines of `storage/logs/laravel.log` (Docker: `/config/www/storage/logs/laravel.log`). |

---

## After a BookStack update

Your theme survives updates. If the **New Sheet** button disappears afterwards, a BookStack change has probably affected the integration, so check this repository for a newer version.

---

## Uninstall

1. Remove `APP_THEME=custom` (or delete the integration files from your theme).
2. Delete the `keys` folder you created in Step 2.
3. Remove the app's access at <https://myaccount.google.com/permissions>.
4. Optionally delete the Google Cloud project.

---

## License

Add your license here (for example MIT).
