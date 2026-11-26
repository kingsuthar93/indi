#!/usr/bin/env python3
"""Builds the static IndiBucket site into _site/ with real Flipkart products.

Run by .github/workflows/build-site.yml every 6 hours. Steps: make a fresh database, fetch
products from the Flipkart API (cron/discover.php), render every page with PHP's built-in
server, rewrite links for static hosting, and write the pages to _site/.

Needs FLIPKART_AFFILIATE_ID and FLIPKART_AFFILIATE_TOKEN in the environment (GitHub secrets).
If they are missing it prints a warning and builds nothing, so the current site stays up.
"""
import html, json, os, re, shutil, socket, sqlite3, subprocess, sys, time, urllib.error, urllib.request

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT = os.path.join(ROOT, "_site")
SITE_URL = os.environ.get("SITE_URL", "").rstrip("/")
DB = os.path.join(ROOT, ".build.sqlite")
PORT = 8765
BASE = f"http://127.0.0.1:{PORT}"


def say(msg):
    print(msg, flush=True)


def run(args):
    say("$ " + " ".join(args))
    return subprocess.run(args, cwd=ROOT, env=ENV).returncode


if not os.environ.get("FLIPKART_AFFILIATE_ID") or not os.environ.get("FLIPKART_AFFILIATE_TOKEN"):
    say("::warning::FLIPKART_AFFILIATE_ID and FLIPKART_AFFILIATE_TOKEN secrets are not set, so no real products can be fetched. "
        "Add them in Settings > Secrets and variables > Actions. Nothing was published; the current site stays up.")
    sys.exit(0)

ENV = dict(os.environ, IB_DB=DB, TZ="Asia/Kolkata")
config_path = os.path.join(ROOT, "app", "config.php")
if os.path.exists(config_path) and not os.environ.get("CI"):
    sys.exit("app/config.php already exists. Run this build on a clean copy (it is meant for GitHub Actions).")
shutil.copy(os.path.join(ROOT, "build", "config.ci.php"), config_path)
for f in (DB, DB + "-journal"):
    if os.path.exists(f):
        os.remove(f)

try:
    if run(["php", "build/setup_db.php"]) != 0:
        sys.exit("::error::Could not create the build database.")
    if run(["php", "cron/discover.php", os.environ.get("IB_CATALOG", "data/catalog.json")]) != 0:
        sys.exit("::error::No products came back from Flipkart. Check the log above: a wrong ID or token shows as HTTP 401 or 403. Nothing was published.")

    server = subprocess.Popen(["php", "-S", f"127.0.0.1:{PORT}", "-t", ROOT], cwd=ROOT, env=ENV,
                              stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    for _ in range(50):
        try:
            socket.create_connection(("127.0.0.1", PORT), timeout=0.2).close()
            break
        except OSError:
            time.sleep(0.1)

    def get(path):
        try:
            with urllib.request.urlopen(BASE + path, timeout=30) as r:
                return r.read().decode("utf-8")
        except urllib.error.HTTPError as e:
            if e.code == 404:
                return e.read().decode("utf-8")
            raise

    con = sqlite3.connect(DB)
    links = {str(i): (a or "", f or "") for i, a, f in con.execute("SELECT id, amazon_url, flipkart_url FROM products")}
    con.close()

    def go_url(pid, store):
        a, f = links.get(pid, ("", ""))
        return (a if store == "a" else f) or "index.html"

    def rewrite(h):
        h = h.replace('"/assets/', '"assets/')
        # Store links go straight to the affiliate link (there is no server to count clicks).
        h = re.sub(r'"/go\.php\?id=(\d+)\\u0026s=([af])"', lambda m: json.dumps(go_url(m.group(1), m.group(2))), h)
        h = re.sub(r'/go\.php\?id=(\d+)&amp;s=([af])', lambda m: html.escape(go_url(m.group(1), m.group(2))), h)
        h = re.sub(r'/product\.php\?slug=([a-z0-9-]+)', r'p-\1.html', h)
        h = re.sub(r'/best\.php\?cat=([a-z0-9-]+)(?:&amp;|&|\\u0026)under=(\d+)', r'best-\1-\2.html', h)
        h = re.sub(r'/blog\.php\?slug=([a-z0-9-]+)', r'g-\1.html', h)
        h = h.replace('"/blog.php"', '"guides.html"')
        h = re.sub(r'/page\.php\?p=([a-z]+)', r'\1.html', h)
        h = re.sub(r'/compare\.php\?[^"]*', 'index.html#tools', h)
        h = h.replace('href="/#', 'href="index.html#').replace('href="/"', 'href="index.html"')
        if SITE_URL:
            h = re.sub(r'<link rel="canonical" href="([^"/][^"]*)">', lambda m: f'<link rel="canonical" href="{SITE_URL}/{m.group(1)}">', h)
        return h

    pages = {"index.html": "/index.php"}
    home = get("/index.php")
    for slug in sorted(set(re.findall(r'/product\.php\?slug=([a-z0-9-]+)', home))):
        pages[f"p-{slug}.html"] = f"/product.php?slug={slug}"
    for cat, under in sorted(set(re.findall(r'/best\.php\?cat=([a-z0-9-]+)&amp;under=(\d+)', home))):
        pages[f"best-{cat}-{under}.html"] = f"/best.php?cat={cat}&under={under}"
    pages["guides.html"] = "/blog.php"
    for slug in sorted(set(re.findall(r'/blog\.php\?slug=([a-z0-9-]+)', get("/blog.php")))):
        pages[f"g-{slug}.html"] = f"/blog.php?slug={slug}"
    for p in ("about", "disclosure", "privacy"):
        pages[f"{p}.html"] = f"/page.php?p={p}"
    pages["404.html"] = "/product.php?slug=__missing__"

    if os.path.isdir(OUT):
        shutil.rmtree(OUT)
    os.makedirs(OUT)
    problems = []
    for name, path in pages.items():
        out = rewrite(get(path))
        for bad in re.findall(r'(?:href|src)="(/[^"]*)"', out):
            problems.append(f"{name}: {bad}")
        if re.search(r"<b>(Warning|Notice|Fatal error|Deprecated)</b>", out):
            problems.append(f"{name}: PHP error in page")
        with open(os.path.join(OUT, name), "w", encoding="utf-8") as fh:
            fh.write(out)
    shutil.copytree(os.path.join(ROOT, "assets"), os.path.join(OUT, "assets"))
    open(os.path.join(OUT, ".nojekyll"), "w").close()
    if SITE_URL:
        urls = "".join(f"  <url><loc>{SITE_URL}/{n}</loc></url>\n" for n in pages if n != "404.html")
        with open(os.path.join(OUT, "sitemap.xml"), "w") as fh:
            fh.write('<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n' + urls + "</urlset>\n")
        with open(os.path.join(OUT, "robots.txt"), "w") as fh:
            fh.write(f"User-agent: *\nAllow: /\nSitemap: {SITE_URL}/sitemap.xml\n")
    server.terminate()
    if problems:
        sys.exit("::error::Build found broken links or PHP errors:\n" + "\n".join(problems[:30]))
    say(f"Built {len(pages)} pages into _site/.")
finally:
    if os.path.exists(config_path):
        os.remove(config_path)
