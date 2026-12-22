# Deploy the backend to AWS (EC2 + Docker)

One small EC2 server runs MySQL, PHP/Apache and Caddy. Caddy gives free, automatic HTTPS.
The app and Swagger docs end up at `https://<your-domain>/machinga/`.

## 1. Create the server (AWS Console → EC2 → Launch instance)

- **AMI:** Amazon Linux 2023
- **Type:** `t3.micro` (or `t3.small` if MySQL feels slow)
- **Key pair:** create one and download the `.pem`
- **Security group, inbound:**
  - SSH 22: **My IP only**
  - HTTP 80: Anywhere (Caddy needs it to get the certificate)
  - HTTPS 443: Anywhere
- **Storage:** 20 GB gp3

Then **EC2 → Elastic IPs → Allocate → Associate** with the instance. This keeps the IP fixed.

## 2. Domain name

- If you own a domain, add an **A record** pointing to the Elastic IP.
- If not, use **sslip.io**: for IP `3.120.45.67` the name `3-120-45-67.sslip.io` already points to it.

## 3. Install Docker on the server

```bash
ssh -i machinga.pem ec2-user@<ELASTIC_IP>
sudo dnf install -y docker
sudo systemctl enable --now docker
sudo usermod -aG docker ec2-user
sudo mkdir -p /usr/local/lib/docker/cli-plugins
sudo curl -sSL https://github.com/docker/compose/releases/latest/download/docker-compose-linux-x86_64 \
  -o /usr/local/lib/docker/cli-plugins/docker-compose
sudo chmod +x /usr/local/lib/docker/cli-plugins/docker-compose
exit   # log in again so the docker group applies
```

## 4. Get the code and start it

On the server:

```bash
sudo dnf install -y git
git clone https://github.com/fussy0064/Machinga-Census-Backend.git ~/machinga-backend
cd ~/machinga-backend/deploy
cp .env.example .env
nano .env                    # set DOMAIN and long random passwords/keys
docker compose up -d --build
docker compose logs -f caddy # wait for "certificate obtained successfully"

# Create the first field officer (asks for phone, name, zone, password)
docker compose exec web php /var/www/html/machinga/tools/setup.php
```

Tip: make random secrets with `openssl rand -hex 24`.

## 5. Test it live

- `https://<DOMAIN>/machinga/health.php` → `{"success":true,"database":"ok"}`
- `https://<DOMAIN>/machinga/docs/` → Swagger UI → run `login.php`, copy the `token`, **Authorize** with it → **Try it out**
  on `POST /upload.php` (pick a small `.jpg` as `photo`), then `GET /traders.php` to see it.
- `https://<DOMAIN>/machinga/list.php` → web table of traders (log in with `ADMIN_USER` / `ADMIN_PASS`)

## 6. Point the app at AWS

In `local.properties` (not committed):

```properties
machinga.baseUrl=https://<DOMAIN>/machinga/
```

Rebuild the app.

## Updating after code changes

Push the changes to GitHub, then on the server:

```bash
cd ~/machinga-backend && git pull
cd deploy && docker compose up -d --build web
# Only when an update says so (safe to repeat): update the database / reset an officer password
docker compose exec web php /var/www/html/machinga/tools/setup.php
```

The database and photos live in Docker volumes (`db_data`, `uploads`). Rebuilding does not delete them.

## Cost and cleanup

A `t3.micro` with 20 GB costs a few USD a month (it may be free-tier). An Elastic IP that is **not**
attached to a running instance is billed, so release it when you delete the server.
