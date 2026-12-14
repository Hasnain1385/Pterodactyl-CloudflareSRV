<div align="center">
  <img src="./icon.svg" alt="Cloudflare SRV Logo" width="104" height="104" />
  <h1>Pterodactyl Cloudflare SRV</h1>
  <p>
    <strong>Automated Cloudflare DNS <code>SRV</code> provisioning, native panel address injection, custom client join domains &amp; in-place GitHub auto-updates for Pterodactyl Blueprint.</strong>
  </p>

  <p>
    <a href="https://github.com/Hasnain1385/Pterodactyl-CloudflareSRV"><img src="https://img.shields.io/badge/Blueprint-Extension-f97316?style=for-the-badge" alt="Blueprint Extension" /></a>
    <a href="https://pterodactyl.io"><img src="https://img.shields.io/badge/Pterodactyl-1.x-0ea5e9?style=for-the-badge" alt="Pterodactyl 1.x" /></a>
    <a href="https://github.com/Hasnain1385"><img src="https://img.shields.io/badge/Dev-Nain%20Digital%20Service-1e293b?style=for-the-badge" alt="Nain Digital Service" /></a>
  </p>
</div>

---

## Overview

**Cloudflare SRV** (`cloudflaresrv`) eliminates raw IP and port sharing for your game servers. Whenever a server is deployed, modified, or deleted in Pterodactyl, the extension automatically manages its Cloudflare `SRV` record and surfaces a clean, portless join domain (`my-smp.yourdomain.com`) across the entire client dashboard.

> **Repository Description:** Automated Cloudflare DNS SRV provisioning for Pterodactyl Blueprint with native panel address injection, custom client join domains, and in-place GitHub auto-updates.

## Key Features

- **Encrypted Cloudflare Integration**
  - Stores your scoped Cloudflare API Token (`Zone -> DNS -> Edit`) encrypted at rest using Laravel's `Crypt` (`APP_KEY`). Never exposed to client browsers or HTML.
- **Full Lifecycle Automation**
  - Real-time Eloquent observers (`ServerObserver`, `AllocationObserver`, `NodeObserver`) react to deployments, port/allocation changes, node moves, renames, suspensions, and deletions.
  - Scheduled reconciliation (`php artisan cloudflaresrv:sync`, every minute) keeps DNS aligned and cleans up orphaned records.
- **Smart Conflict Handling & Record Adoption**
  - Automatically adopts matching Cloudflare records and avoids slug collisions on auto-generated subdomains.
  - Includes an **Adopt & Overwrite Unmanaged Records** toggle plus 1-click **Adopt** actions on conflicted records in Admin.
- **Native Client Panel Integration**
  - **Join Domain Menu Tab**: Dedicated `Join Domain` tab in the server navigation bar (`/server/:id/domain`).
  - **Console Address Injection**: Displays a copyable **Join Address** card and injects the SRV domain directly into the panel's native **Address** field and dashboard server list cards.
  - **Primary Network Allocation**: Displays the Cloudflare SRV domain as the **Primary** allocation at the top of the **Network** tab while marking the underlying `ip:port` allocation as **Fallback**.
  - **Client Subdomain Customization**: Authorized users can set custom subdomains (with length, format, reserved-word, and DNS collision checks) or reset back to the auto-slug.
- **Flexible Target & Per-Egg Control**
  - Supports **Per-Node Public IP** (with automatic unproxied Cloudflare `A`/`AAAA` record management), **Allocation IP Alias -> Node FQDN**, **Node FQDN only**, **Global Custom Target**, and **Per-Node Target Overrides**.
  - Defaults Minecraft Java eggs to `_minecraft._tcp`, with per-egg enable toggles and custom `_service` / `_protocol` rules.
- **Velocity Proxy Integration (Local & GRE Edge Wings Nodes)**
  - Automatically registers multiple client servers behind a panel-hosted Velocity proxy (on your local node or a GRE-tunneled edge Wings node) via Pterodactyl's Wings API.
  - Syncs each server's dynamic join address into `[forced-hosts]` and its panel private IP & port (or per-node **Local / GRE IP** override) into `[servers]`, cleans placeholder defaults, enables `[ping-passthrough]`, configures `modern` / `legacy` real player IP forwarding (including `forwarding.secret` and backend `config/paper-global.yml` / `paper.yml` / `spigot.yml` / `server.properties`), and sends `velocity reload` automatically.
- **In-Place GitHub Auto-Updater**
  - Check for new releases and apply updates directly from `https://github.com/Hasnain1385/Pterodactyl-CloudflareSRV` via the Admin **Updates** tab or `php artisan cloudflaresrv:update` (with optional daily scheduler auto-update).

---

## Installation

### Option A: Install `.blueprint` Package (Recommended)

1. Ensure [Blueprint](https://blueprint.zip) is installed in your Pterodactyl directory (default `/var/www/pterodactyl`).
2. Download `cloudflaresrv.blueprint` from [Releases](https://github.com/Hasnain1385/Pterodactyl-CloudflareSRV/releases) (or build it locally with `./build.sh`).
3. Install the extension:
   ```bash
   cd /var/www/pterodactyl
   blueprint -i cloudflaresrv.blueprint
   ```
   *(If Blueprint reports a `target` version warning, check `blueprint -v`, update `target` in `conf.yml`, and run `./build.sh`.)*

### Option B: Build from Source

```bash
git clone https://github.com/Hasnain1385/Pterodactyl-CloudflareSRV.git
cd Pterodactyl-CloudflareSRV
./build.sh
cp cloudflaresrv.blueprint /var/www/pterodactyl/
cd /var/www/pterodactyl
blueprint -i cloudflaresrv.blueprint
```

### Scheduler Setup

Ensure Pterodactyl's cron is active so `php artisan schedule:run` executes `cloudflaresrv:sync` every minute (and `cloudflaresrv:update` daily if enabled):

```bash
php artisan cloudflaresrv:sync
php artisan cloudflaresrv:update
```

---

## Configuration

1. Open **Admin -> Extensions -> Cloudflare SRV**.
2. In **API & DNS Configuration**:
   - Create a Cloudflare API Token with **Zone -> DNS -> Edit** permission for your domain.
   - Enter **Cloudflare API Token**, **Zone ID**, and **Base Domain** (e.g. `yourdomain.com`).
   - Enable the integration and click **Save All Settings**.
3. Click **Test Connection** to verify API access.
4. Adjust **Nodes & Eggs** overrides if needed, then click **Sync Deployed Servers**.

### DNS Notes

- Example player join address: `geo-smp.yourdomain.com`
- Created Cloudflare DNS record:
  - **Type**: `SRV`
  - **Name**: `_minecraft._tcp.geo-smp.yourdomain.com`
  - **Data**: Priority `0`, Weight `0`, Port `25565`, Target `node1.yourdomain.com`
- Ensure your SRV target hostname has an **unproxied (DNS-only, grey cloud)** `A` / `AAAA` record in Cloudflare so game clients can resolve it.

---

## In-Place Updates

- **From Admin Panel**: Open **Admin -> Extensions -> Cloudflare SRV -> Updates**, click **Check GitHub for Updates**, then click **Install Update Now**.
- **From SSH (Full Blueprint CLI Rebuild)**:
  ```bash
  cd /var/www/pterodactyl
  php artisan cloudflaresrv:update
  ```

---

## Developer

Developed & maintained by **[Nain Digital Service](https://github.com/Hasnain1385)**.
