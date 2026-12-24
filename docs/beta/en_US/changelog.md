> 2026-12-24
  + V4.0.13
  + **Battery and Wi-Fi of battery cameras: last resort on the old Blink host**: if both V4.0.12 endpoints fail, the plugin retries the usual endpoint on the old host `rest.<region>.immedia-semi.com` (used up to V4.0.6). That host's certificate does not match its name: this single call is made **without TLS verification**, so the Blink account token is sent without certificate check. The log shows which endpoint was used.

> 2026-12-23
  + V4.0.12
  + **Battery and Wi-Fi of battery cameras: second Blink endpoint**: if the usual endpoint does not return the camera status, the plugin tries `/network/…/camera/…/config` (the one used by the blinkpy library), on the same host with TLS verification. The one that answers is remembered and tried first afterwards.
  + The plugin log shows, without debug mode, which endpoint provided battery and Wi-Fi, or the HTTP codes received if none answers (last values are then kept).

> 2026-12-20
  + V4.0.11
  + **Battery and Wi-Fi at 1 % and 0 on battery cameras (reported since V4.0.7)**: when Blink did not return the camera status (HTTP error or incomplete answer), the plugin wrote battery 1 % and Wi-Fi 0, which also raised a false low-battery alert. It now keeps the last known values and logs Blink's answer (HTTP status) in debug mode.

> 2026-12-19
  + V4.0.10
  + **History: faster and clearer**:
  + Opening the history no longer re-saves the device (which triggered Blink calls): about 3 seconds saved on each opening, even in "Camera thumbnails" mode.
  + Date/time range filter ("From … to …"), applied on the server before the maximum number of videos, so older videos can be found. Downloads (all or per day) follow the filter, and a day only partly covered says so ("filtered from 10:00 to 14:30").
  + Reorganised toolbar: number of media shown next to the mode buttons, with an explanation when the list is limited; count per day next to the date ("19/12/2026 — 15 videos").
  + "Video thumbnails" mode: clicking a thumbnail plays the matching video.
  + Times shown as 14:52:27, thumbnails loaded while scrolling.
  + Fixes: JavaScript error when the camera is not connected, window title broken by a camera name containing an apostrophe.
  + V4.0.9
  + **Device page: faster loading**:
  + The Account / System / Camera lists are filled by a single asynchronous request instead of about fifteen synchronous requests that blocked the browser. The server now queries Blink only for the device's account (not for every declared account, several times), and caches the list of systems and cameras for 5 minutes. The "Reload" button reads the data from Blink again.
  + Loading is no longer started twice when a device is opened.
  + Commands tab: removed one useless AJAX request per command.
  + Changing account, system or camera saves the device once (instead of once per list).

> 2026-12-18
  + V4.0.8
  + **Views usability, aligned with the Jeedom 4.4 plugin template**:
  + **Plugin page**: core-styled buttons (correct in dark theme), search field, table display, message when there is no device. Camera type and storage, which were cut off on the cards, are shown as a tooltip and in table mode.
  + **Device page**: grouped buttons, two-column layout (settings on the left, Blink information as a table on the right), parent objects shown as a tree, field help, comment field.
  + **Commands tab**: core ID and State columns, options shown according to the command type, no more fixed background colours. "Return state" fields remain available in the command advanced configuration.
  + **Plugin configuration**: consistent sections and grid, normal-size checkboxes, "Copy" button for the webhook URL, Jeedom-style confirmation.
  + Fix: the "Show camera thumbnail if no video" checkbox is no longer forced on when opening the configuration.
  + V4.0.7
  + **Blink cloud clip deletion restored (to be confirmed)**: since the move to the v4 API (V4.0.3), deleting a clip only removed the local file. Cloud deletion is sent to Blink again, using the clip's v4 id. No v4 deletion endpoint is documented, so the former endpoint (`/api/v1/accounts/{id}/media/delete`) is used: whether it accepts v4 ids is not verified yet. The result (Blink status and response) is written to the log in debug mode (`deleteMediaCloud: ...`).
  + Fix: the id is sent without conversion (above `PHP_INT_MAX` it would have been rounded), and success code `711` is recognised whether returned as a number or a string (it was only recognised as a string).
  + **TLS verification re-enabled on the Blink REST API**: calls now go to `rest-<region>.immedia-semi.com` instead of `rest.<region>.immedia-semi.com`. The new name is covered by Blink's certificate (`*.immedia-semi.com`), so certificate verification is now enabled for every call made by the plugin (the `verify => false` option is no longer used anywhere). This URL form is the one already used for `tier_info` and by the blinkpy library. **WARNING**: as for authentication since V4.0.4, a server without an up-to-date CA certificate bundle will no longer be able to reach the Blink API.

> 2026-11-29
  + V4.0.6
  + **Fix**: `count(): Argument #1 ($value) must be of type Countable|array, null given` error when opening the "Blink accounts" window (introduced in V4.0.5): the number of accounts was displayed before the configuration was loaded. Data is now loaded before the header, and the account list is protected against a missing value.

> 2026-11-29
  + V4.0.5
  + **"Blink accounts" window: ergonomics**:
  + **Adding an account**: single form (e-mail + password), address validation and duplicate detection before sending, Enter key supported, "Add and test connection" button (the connection is tested right after adding and the PIN code field is displayed if Blink asks for it). Without a password, focus goes to the new account's password field.
  + **Deletion protected by a confirmation**: deleting an account and "Delete all accounts" (which had none) now ask for confirmation, showing how many equipments use the account. "Delete all accounts" is now red, in a separate "Danger zone".
  + The list shows the number of accounts and a message when it is empty. The window is cleanly reloaded after each addition or deletion.
  + Fix: deleting an account now really removes its entry from the configuration (it used to leave an empty entry).
  + English translations of the new texts of the accounts window and of the AJAX error messages (`core/i18n`).

> 2026-11-29
  + V4.0.4
  + **Security fixes (batch 2)**:
  + **Blink password**: the "Blink accounts" window is restricted to administrators and no longer injects the decrypted password into the page. An empty field keeps the stored password (saving an empty password is refused server-side).
  + **Logs**: secrets (tokens, passwords, PIN code, `Authorization`/`Bearer` headers, `code_verifier`) are masked before being written to the log, as well as serial numbers, MAC/IP addresses and the local part of e-mail addresses. AJAX actions no longer log account configuration values.
  + **AJAX actions**: the equipment (`ideq`) must exist and belong to the plugin, the e-mail address and PIN code are validated, `update_cfg_account` only accepts the `pwd`, `new` and `verif` keys. `getNetwork` / `getCamera` responses are built with `json_encode` (names containing quotes no longer break the response).
  + **Detection webhook**: invalid token attempts are rate limited (10 per 5 minutes per address, a call with the right token is never blocked), body size limited to 16 KiB, `source`, `timestamp`, `network_id` and `camera_id` fields validated. The token is still accepted in the URL but the `X-Blink-Token` header should be preferred (the URL shows up in web server logs).
  + The OAuth device identifier is generated with `random_bytes` (UUID v4) instead of `mt_rand`.
  + Values injected into the JavaScript of the Accounts and History windows are encoded with `json_encode`.

> 2026-11-29
  + V4.0.3
  + **Major fix: new clips not detected since 11/19 (cloud storage)**: Blink no longer feeds the old `media/changed` (v2) endpoint; the official app now uses `POST /api/v4/accounts/{id}/media`. The plugin now reads that list (cursor pagination with `pagination_key`, 200 clips per page) and converts it to its internal format. Camera clips (including `liveview`) are detected and downloaded again.
  + **WARNING**: clip identifiers change with the v4 API. After the update, the latest clips (up to `nb_max_video` per camera) are downloaded again under their new identifier, and old local files that no longer match the cloud list are deleted by the hourly cleanup.
  + Deleting a clip **on the Blink cloud** is not possible for v4 clips (the old delete endpoint does not know them): only the local file is deleted.
  + **Security**: only the path of the media URLs returned by Blink is kept, the token is never sent to a host other than the Blink API.
  + **Robustness**: a failed media download no longer leaves an empty file (which was then considered present); if reading the clip list fails, no local file is deleted.
  + `reformatVideoDatas()` builds its JSON with `json_encode` (camera names containing quotes no longer break the list).
  + Removed the temporary `[TMP-DIAG]` and `[TMP-DIAG-V4]` diagnostic lines.

> 2026-11-29
  + V4.0.2
  + **Last clip detection (test)**: `getLastEvent()` only read page 1 of the Blink `media/changed` API although the clip order is not chronological from one page to another. All pages are now scanned (until an empty page, 10 max) and the most recent clip is kept. 60 s cache of raw pages to limit Blink calls. Temporary `[TMP-DIAG]` diagnostic lines in the log.
  + **OAuth session kept on transient refresh failures**: transient errors (network/DNS/timeout, 5xx, 429, 408) during token refresh or `tier_info` retrieval are now distinguished from real refusals (4xx). A transient error keeps the stored session and the refresh is retried at the next cron, which avoids needlessly asking for an SMS PIN code (2FA) again. After 24 consecutive transient failures (about 1 day of outage), the plugin falls back to a full OAuth authentication.
  + **Security fixes**:
  + **TLS verification re-enabled** on authentication calls (`api.oauth.blink.com`) and `tier_info` (the `verify => false` option has been removed). **Exception**: calls to the `rest.<region>.immedia-semi.com` REST API remain without certificate verification, because Blink serves a certificate that does not match the name for these hosts (cURL error 60 seen in the `prde` region). **WARNING**: a server without an up-to-date CA certificate bundle will no longer be able to authenticate with Blink.
  + **Archive download** (`downloadFiles.php`, `downloadFilesZip.php`): no more shell calls (`system`/`tar`), archives are built in PHP. The folder must be inside `medias/`, the filter is restricted to `A-Z a-z 0-9 _ . * -` characters, the archive name is sanitized. Administrators only.
  + **Media deletion**: no more `rm` through the shell, deletion is done in PHP and limited to the plugin `medias/` folder.
  + **`getResource.php`**: path canonicalized and confined to the plugin folder (prevents reading files outside the plugin through `../`), the requested path is no longer displayed in the 404 page.
  + Fix: deleting a media in the Blink cloud is now done before deleting the local file (otherwise it never ran).
  + Fix: the "Download all" link in the history used an undefined variable.

> 2026-07-03
  + V4.0.1
  + **Drastic reduction of log volume and Blink API calls**: the refresh cycle (`cronRefresh`) used to call `getHomescreenData()` once per camera (~10 API calls + 10 full payload dumps in the log every 5 minutes for a 10-camera account). Homescreen data is now fetched **once per account** and shared across `refreshCameraInfos()`, `getCameraThumbnail()`, `getBlinkDeviceType()` and `getLastEventDate()` for all cameras in the cycle.
  + **No more raw `print_r()` payload dumps** in debug logs (accounts, cameras, networks, sync modules): replaced with readable summaries (`id`, `name`, `status`, `battery`, ...).
  + **Fixed log levels**: real API call failures (camera/system arm-disarm, video list retrieval) now log as `error` instead of `debug`; a detected camera event and the cron cycle summary now log as `info`. `debug` level is now reserved for one-off diagnostics.
  + Uniformized `isset($datas['message'])` check before reading any `getHomescreenData()` response, including in `getCameraThumbnail()` (avoids PHP warnings when the Blink API returns an error).

> 2026-06-24
  + Security fix

> 2026-04-28
  + V4.0.0
  + **Major "Force download" fix**: on accounts with several very active cameras, less active ones could miss their most recent videos — pagination stopped after a few pages "without this camera" even though further pages contained tonight/today's videos. Loop refactored: direct walk of the Blink `/media/changed` API (server-side descending order), per-camera filtering on the plugin side, stop as soon as `nb_max_video` videos are collected FOR the camera. True end of pagination is detected via the raw response (all cameras), not an arbitrary empty-page counter. As a result, the most recent `N` videos are always kept regardless of the other cameras' pace.
  + Side fixes in `forceCleanup`: download cache sorted by date (key `<id>-<YYYY-MM-DD_HHMMSS>.mp4`) instead of Blink URL, strict `array_search() === false` comparisons (index 0 no longer triggers false negatives on `last.mp4`).
  + **Internal refactor**: OAuth flow extracted to a `BlinkOAuthTrait` (`core/class/BlinkOAuthTrait.php`) to split the monolithic class file.
  + **Centralized `apiCall()` wrapper** for authenticated Blink REST calls: automatic handling of 401 (`refresh_token` + retry), 429 (respect `Retry-After`) and 5xx (backoff + retry). `queryGet` and `queryPost` now go through this wrapper.
  + **On-demand `refresh_token` refresh** (on 401), in addition to the existing hourly cron: no more service gap between token expiry and the next cron.
  + **Detection notifications webhook**: new endpoint `/plugins/blink_camera/core/php/notification.php` protected by a shared token. An external service can POST a JSON payload (`network_id`, `camera_id`, `source`, `timestamp`) to immediately trigger a refresh of the matching camera. URL and token visible (and regeneratable) in the plugin configuration.
  + New hidden info command `last_motion_event` updated on each webhook hit (usable as a scenario trigger without waiting for the polling cron).

> 2026-04-27
  + V3.2.0
  + **Migration to the new OAuth 2.0 (PKCE) authentication flow** following the Blink API change in late 2025.
  + Login now uses the `api.oauth.blink.com` endpoints (authorize / signin / 2fa / token) with `code_verifier` / `code_challenge` generated by the plugin.
  + `refresh_token` handling: the plugin automatically renews the access token every hour (hourly cron) without prompting for the PIN code.
  + The PIN code is still requested for the first sign-in or when a new device has not yet been validated by Blink.
  + Session cookie jar is persisted to stay compatible with Blink's Next.js web flow.
  + `tier_info` (region) is automatically fetched after authentication.
  + **WARNING**: after upgrading, it is recommended to re-enter the password + PIN code for each Blink account to refresh the OAuth tokens.

> 2025-09-06
  + PHP 8.3 compatibility fixes (Thanks Romain-Grosos)

> 2024-10-17
  + Version 3.0 become "stable"
  + **WARNING : WITH THIS VERSION YOU HAVE TO MODIFY YOUR PLUGIN AND CAMERA CONFIGURATION**
  + See below

> 2024-08-15
  + V3.0.1
  + Add a configuration to limit the number of Blink's servers calls (Every minutes, every 5 min., etc).

> 2024-04-07
  + V3.0.0
  + This version is compliant with Jeedom 4.4 (without JQuery)
  + Support of several Blink accounts

> 2024-01-09
  + V2.8.2
  + Fix of the connexion errors with message "406 Not Acceptable"

> 2023-11-03
  + V2.8.1
  + Addition of actions "Arm camera" et "Disarm camera" for the "Mini" and "Doorbell"
  + For the "last event" info and the dates in the "history" view: The dates are displayed in French format if Jeedom is configured in French (otherwise the usual Jeedom date format is displayed)
  + History view: Added an option to only load the video if clicked.
  + [**&rarr; See documentation**](https://d9-197.github.io/blink_camera/beta/fr_FR/?theme=dark)

> 2023-08-12
  + V2.8.0
  + Addition of the option "Widget width" in thumbnails size (config du plugin)
  + **Download of local storage videos (USB support).**
  + Addition of an "health" page
  + **Addition of camera model names in the equiments list**
  + Addition of a "template" for the "battery" info : Display a "plug" icon when plugin detect that camera is AC powered.
  + Addition of a "magnifying glass" in the "History" view if the thumbnail size have been reduce.
  + **"History" view opening is faster (no new download of videos/images**
  + **Addition of a button to automaticaly add all the cameras**

> 2023-07-04
  + V2.7.1 Beta
  + Security fix.

> 2023-04-14
  + V2.7.0 Beta
  + **Addition of special widget for "arm status","arm" and "desarm" commands of cameras or systems.** See documentation for more details.

> 2023-03-23
  + V2.6.0
  + Addition of an "offline" mode: when the Blink servers are inaccessible or when the password has expired, the plugin uses the videos, photos and info already present in Jeedom.
  <br><br>
  + Camera thumbnails ("Take photo") are now saved:
  + They are accessible in the historical view.
  + Blink only allows you to retrieve the last photo, the photos are saved in Jeedom as they are found.
  + Example 1: If you delete a photo from the historical view, it can no longer be found (unless it was the last photo from the camera).
  + Example 2: if your Jeedom cannot connect to Blink servers for a certain period of time, it is possible that photos taken during this time will never be downloaded.
  
> 2023-02-14
  + V2.5.1
  + Fix the issue with thumbnails display in historical view

> 2023-02-03
  + V2.5.0
  + Add option between display thumbnails or videos in the Historical view : new switch on the top of the view (the last choise is save in configuration for each camera)

> 2023-01-17
  + V2.4.0
  + Take into account (partially) of the Blink Doorbell

> 2022-06-28
  + V2.3.2
  + Modification of the retrieval of temperature values

> 2022-06-02
  + V2.3.1
  + Security fix
  
> 2022-05-03
  + V2.3.0
  + Add action "Take a picture"
  + Sécurité - Addition in the configuration of the plugin of _"Block access to URLs of videos and images without being authenticated in Jeedom?"_
    - If the box is checked, the URLs of the videos (and images) can only be opened if the user is already connected to Jeedom
    - If the box is not checked, the urls are freely accessible

> 2022-04-06
  + V2.2.0
  + Fix camera thumbnail display
  + security patch

> 2022-02-17
  + V2.1.0
  + Change thumbnail display : thumbnail of the camera can be display if no video is available (not for Blink Mini camera).
  + Fix the issue of displaying messages in the configuration view (since Jeedom v4.2)
  
  > 2021-02-10
  + V2.0.1
  + Fix issue with new login API
  + Authentication with pin code send by SMS has not yet been tested. So it may not work

> 2020-08-26
  + V2.0.0
  + Allow two factors authentication (password + pin code send by Blink)

> 2020-02-28
  + Fix sort of videos in historical view
  + Update the file names of downloads from historical view

> 2020-02-26
  + Fix URL to last video and last thumbnail
  + Add battery pourcentage information 

> 2020-02-01 
  + Add URL to last video and last thumbnail

> 2019-10-06
  + Fix camera list (new equipment)

> 2019-09-19
  + Update the configuration management

> 2019-08-08
  + Stable version

> 2019-07-21
  + First beta version 
