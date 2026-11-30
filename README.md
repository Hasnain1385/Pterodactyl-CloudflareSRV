# Cloudflare SRV (`cloudflaresrv`) for Pterodactyl Blueprint

Automatically creates, updates, and removes Cloudflare DNS `SRV` records for deployed Pterodactyl servers, displays a clean copyable primary join URL on the Console & Network pages, and lets clients customize their join subdomain directly from the Network tab.

## Features

- **Secure Server-Side Cloudflare Credentials**: Stores your Cloudflare API Token encrypted via Laravel's `Crypt` (`APP_KEY`) alongside your Zone ID and base domain. Tokens are never sent to clients or echoed in HTML.
- **Automatic Lifecycle Sync**:
  - Real-time Eloquent observers (`ServerObserver`, `AllocationObserver`, `NodeObserver`) react when servers deploy, change allocations/ports, move nodes, or are deleted.
  - Scheduled Blueprint console task (`cloudflaresrv:sync` every minute) reconciles deployed servers and cleans up Cloudflare SRV records if a server was deleted/terminated.
  - Diff-based syncing: skips Cloudflare API calls when nothing changed, and only updates/deletes records managed by this extension (`cf_record_id`).
- **Flexible Target Resolution**:
  - Uses Allocation IP Alias with fallback to Node FQDN by default (or Node FQDN only, or Global Custom Target like `onboard.nexpk.com`), plus optional per-node target overrides in Admin.
- **Per-Egg SRV Configuration**:
  - Automatically defaults Minecraft Java eggs to `_minecraft._tcp`, with per-egg enable toggles and custom `_service` / `_protocol` settings in Admin.
- **Clean Primary & Fallback Secondary UI (Theme-Safe)**:
  - **Console Sidebar**: Displays a Primary **Join Address** card (`geo-smp.sastahost.qzz.io`) with one-click copy, fallback `node:port` subtitle, and a quick `Customize` link.
  - **Network Tab**: Displays the **Primary Connection Address** card at the top with inline subdomain editing, `Reset` to auto-slug, and labels the native allocations list below as **Fallback Allocations (Secondary)**.

## Installation

### Option A: Install `.blueprint` package (Recommended)

1. Ensure [Blueprint](https://blueprint.zip) is installed on your Pterodactyl Panel (default `/var/www/pterodactyl`).
2. Copy `cloudflaresrv.blueprint` to `/var/www/pterodactyl/` (or build it from source anytime using `./build.sh`).
3. Install the extension:
   ```bash
   cd /var/www/pterodactyl
   blueprint -i cloudflaresrv.blueprint
   ```
   *(If Blueprint warns about a `target` mismatch, check `blueprint -v`, update `target` in `conf.yml`, and run `./build.sh` to rebuild `cloudflaresrv.blueprint`.)*

### Option B: Blueprint Dev Build

1. Copy the extension files into `<panel>/.blueprint/dev/cloudflaresrv`:
   ```bash
   cd /var/www/pterodactyl
   mkdir -p .blueprint/dev/cloudflaresrv
   cp -r /path/to/Pterodactyl-CloudflareSRV/{conf.yml,README.md,admin,app,dashboard,data,database,routers} .blueprint/dev/cloudflaresrv/
   ```
2. Build & install with Blueprint:
   ```bash
   blueprint -b
   ```

4. Ensure Pterodactyl's cron/scheduler is running so `php artisan schedule:run` executes `cloudflaresrv:sync` every minute. You can also run it manually:
   ```bash
   php artisan cloudflaresrv:sync
   ```

## Admin Configuration

1. Open **Admin → Extensions → Cloudflare SRV**.
2. Create a scoped Cloudflare API Token with **Zone → DNS → Edit** permission for your domain's zone.
3. Enter your **Cloudflare API Token**, **Zone ID**, and **Base Domain** (e.g. `sastahost.qzz.io`), check **Enable**, and save.
4. Click **Test Cloudflare Connection** to verify API access.
5. Configure **SRV Target Host Mode** (e.g. *Allocation IP Alias, fallback to Node FQDN* or *Per-Node Target Overrides* such as `onboard.nexpk.com`) and review **Per-Egg SRV Configuration**.
6. Click **Sync Deployed Servers** to provision SRV records for existing servers.

## Cloudflare DNS Notes

- Example player join address: `geo-smp.sastahost.qzz.io`
- Created Cloudflare DNS record:
  - Type: `SRV`
  - Name: `_minecraft._tcp.geo-smp.sastahost.qzz.io`
  - Priority: `0`, Weight: `0`, Port: `35566`, Target: `onboard.nexpk.com`
- Make sure your SRV target hostname (e.g. `onboard.nexpk.com` or node FQDN) has an unproxied (DNS-only, grey cloud) `A` / `AAAA` record in DNS so game clients can resolve it.
