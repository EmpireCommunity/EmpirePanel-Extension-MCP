# Web server setup

## Required: the panel's own nginx

The extension registers the root-level discovery routes itself (plain routes added from its provider, ahead of the
panel's SPA catch-all). But the panel's own nginx config, in both the official Docker image
(`ghcr.io/pterodactyl/panel`) and the documented native install, contains:

```nginx
location ~ /\. { deny all; }
```

That returns **403** for `/.well-known/...` and `/mcp/.well-known/...` before the request reaches PHP, so OAuth discovery
fails (`/mcp` itself still works). Add the blocks below **before** the `location ~ \.php$` block. Prefix (`^~`) matches
take priority over regex locations, so they skip the dotfile deny; everything still goes to PHP, and other dotfiles
(`/.env`) stay denied.

```nginx
    # EmpirePanel MCP: OAuth discovery and MCP routes. Prefix (^~) matches skip the dotfile deny below,
    # which would otherwise block /.well-known/ and /mcp/.well-known/. Everything still goes to PHP.
    location ^~ /.well-known/oauth- {
        try_files $uri /index.php?$query_string;
    }
    location ^~ /.well-known/openid-configuration {
        try_files $uri /index.php?$query_string;
    }
    location ^~ /mcp/ {
        try_files $uri /index.php?$query_string;
    }
```

**Docker image.** The config is `/etc/nginx/http.d/panel.conf` inside the container. It lives in the
`/etc/nginx/http.d` volume and is created from `.github/docker/default.conf` only when missing, so your edit persists
across upgrades and re-creation (and an updated default will not overwrite it). Edit it (for example with
`docker exec -it <panel> vi /etc/nginx/http.d/panel.conf`, or on the host side of the volume), then:

```bash
docker exec <panel> nginx -t && docker exec <panel> nginx -s reload
```

**Native install.** Edit the panel's nginx site file (for example `/etc/nginx/sites-available/pterodactyl.conf`), add the
blocks before `location ~ \.php$`, then `nginx -t && systemctl reload nginx`.

Verified live on 2.0.0-beta.4 (Docker image): discovery returns JSON 200, `/.env` stays 403, `/mcp/.env` falls through to
the panel's SPA page. Run the check at the bottom of this page.

# Reverse proxy in front of the panel (optional fallback)

**The rest of this page is optional.** Use the rewrites below only if a proxy or web server in front of the panel answers
`/.well-known/` before the request reaches the panel (a static `.well-known` directory, a catch-all `location`, a CDN
rule), which shows up as HTML or a 404 instead of JSON. A 403 means the panel's own nginx step above is missing.

EmpirePanel MCP serves its OAuth discovery documents both under `/mcp/.well-known/...` and at the site root. Strict MCP clients (following RFC
9728 / RFC 8414 path rules for a server at `/mcp`) request them at the **site root** instead:

| Client requests | Must be answered by |
|---|---|
| `/.well-known/oauth-protected-resource/mcp` | `/mcp/.well-known/oauth-protected-resource` |
| `/.well-known/oauth-authorization-server/mcp` | `/mcp/.well-known/oauth-authorization-server` |
| `/.well-known/openid-configuration/mcp` | `/mcp/.well-known/openid-configuration` |
| *(optional, legacy)* `/.well-known/oauth-protected-resource` | `/mcp/.well-known/oauth-protected-resource` |
| *(optional, legacy)* `/.well-known/oauth-authorization-server` | `/mcp/.well-known/oauth-authorization-server` |

The extension answers all five itself. If something in front of the panel answers them instead (or you prefer to keep them out of
PHP), the proxy must **rewrite** them to the `/mcp/.well-known/...` documents (an internal rewrite, not a redirect).

Clients that read the `resource_metadata` URL from the `WWW-Authenticate` header of the 401 response never need the root paths. Replace `panel.example.com` with your host.

## nginx

Add inside the panel's `server { ... }` block, before the `location /` that sends requests to PHP. Use the same
`fastcgi_*` handling your `location /` uses; the simplest form is an internal rewrite:

```nginx
location = /.well-known/oauth-protected-resource/mcp   { rewrite ^ /mcp/.well-known/oauth-protected-resource last; }
location = /.well-known/oauth-authorization-server/mcp { rewrite ^ /mcp/.well-known/oauth-authorization-server last; }
location = /.well-known/openid-configuration/mcp       { rewrite ^ /mcp/.well-known/openid-configuration last; }
# optional, legacy clients
location = /.well-known/oauth-protected-resource       { rewrite ^ /mcp/.well-known/oauth-protected-resource last; }
location = /.well-known/oauth-authorization-server     { rewrite ^ /mcp/.well-known/oauth-authorization-server last; }
```

`last` restarts location matching with the new path, so it reaches the panel's normal `location /` (PHP) handling.
Reload with `nginx -t && systemctl reload nginx`. If another `location` already handles `/.well-known/` (for example
for Let's Encrypt), the `=` exact matches above take priority over prefix matches.

## Traefik v3 (Docker labels)

Add a second router on the same host with a higher priority, a `replacepathregex` middleware and the **same service**
as the panel. Example labels on the panel container (adjust the router name `panel`, entrypoint and TLS to match your
existing labels; the service name must be the one your existing router uses):

```yaml
labels:
  - traefik.http.routers.panel-wellknown.rule=Host(`panel.example.com`) && PathRegexp(`^/\.well-known/(oauth-protected-resource|oauth-authorization-server|openid-configuration)(/mcp)?$`)
  - traefik.http.routers.panel-wellknown.priority=1000
  - traefik.http.routers.panel-wellknown.entrypoints=websecure
  - traefik.http.routers.panel-wellknown.tls=true
  - traefik.http.routers.panel-wellknown.service=panel
  - traefik.http.routers.panel-wellknown.middlewares=panel-mcp-wellknown
  - traefik.http.middlewares.panel-mcp-wellknown.replacepathregex.regex=^/\.well-known/(oauth-protected-resource|oauth-authorization-server|openid-configuration)(/mcp)?$
  - traefik.http.middlewares.panel-mcp-wellknown.replacepathregex.replacement=/mcp/.well-known/$$1
```

Notes: in Docker Compose labels `$$` is a literal `$`. `service=panel` must match the service defined by your
existing panel router (`traefik.http.services.panel...`). The `(/mcp)?` part makes the regex cover both the three
required paths and the two optional legacy ones. Any middlewares your existing router applies (security headers, IP allow lists) must
be added to `panel-wellknown.middlewares` too, because routers do not inherit middlewares from each other unless they
are set on the entrypoint.

## Caddy

```caddyfile
panel.example.com {
    @mcpwk path_regexp mcpwk ^/\.well-known/(oauth-protected-resource|oauth-authorization-server|openid-configuration)(/mcp)?$
    rewrite @mcpwk /mcp/.well-known/{re.mcpwk.1}

    # ... your existing panel configuration (php_fastcgi / reverse_proxy)
}
```

`rewrite` is internal, so the panel receives the new path. Keep it above the `php_fastcgi`/`reverse_proxy` handler (or
wrap both in a `route { }` block) so the order is explicit.

## Apache (httpd)

Needs `mod_rewrite`. In the panel's `<VirtualHost>` (or the `.htaccess`/`<Directory>` section before the panel's own
rewrite rules):

```apache
RewriteEngine On
RewriteRule ^/?\.well-known/(oauth-protected-resource|oauth-authorization-server|openid-configuration)(/mcp)?$ /mcp/.well-known/$1 [PT,L]
```

In a `<Directory>` or `.htaccess` context the pattern has no leading slash; the `/?` above handles both. `PT` passes the
rewritten URL on to the rest of the request handling.

## Cloudflare and other CDNs in front

Cloudflare may cache `.well-known` responses; that is harmless (the documents rarely change) but purge the URLs after
changing `APP_URL`. Also configure the panel's trusted proxies so the real client IP is used (see the README,
Limitations).

## Check

```bash
curl -s https://panel.example.com/.well-known/oauth-authorization-server/mcp
```

It must return JSON that contains `"issuer": "https://panel.example.com/mcp"`. If you get HTML (the panel's web page)
or a 404, a proxy rewrite is not active; a 403 means the panel's own nginx blocks are missing (top of this page). Also check:

```bash
curl -s https://panel.example.com/.well-known/oauth-protected-resource/mcp   # "resource": "https://panel.example.com/mcp"
curl -s -i -X POST https://panel.example.com/mcp                             # 401 with a WWW-Authenticate header
```

These configurations follow each server's documented directives but were not run against a live proxy by the
author of this document; run the `curl` checks above after applying them.
