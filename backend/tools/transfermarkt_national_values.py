#!/usr/bin/env python3
"""
Build a compact national-team squad-value timeline from the FREE, no-auth
dcaribou/transfermarkt-datasets raw data (public Cloudflare R2 DVC remote).

Source (open data, no credentials):
  - players.json.gz   : player_id -> citizenship / national_team / caps
  - market_values.json: player_id -> full dated market-value timeline

Method: for each country and each month, sum the market value (as-of that month)
of the country's top-N most valuable players who have played for its national
team (proxy for the current squad). Dated, so it's point-in-time / leak-free.

Output: backend/database/data/transfermarkt_national_values.csv
        columns: country,as_of_date,squad_value_eur,players_counted

Re-run occasionally (Transfermarkt values move ~quarterly). Heavy: downloads a
few hundred MB. Run: python3 backend/tools/transfermarkt_national_values.py
"""
import gzip
import io
import json
import os
import sys
import urllib.request
from collections import defaultdict
from datetime import date, datetime

R2 = "https://pub-e682421888d945d684bcae8890b0ec20.r2.dev/dvc"
GH = "https://raw.githubusercontent.com/dcaribou/transfermarkt-datasets/master"

TOP_N = 23          # squad size proxy
YEARS = range(2016, 2026)
START = date(2017, 1, 1)
OUT = os.path.join(os.path.dirname(__file__), "..", "database", "data",
                   "transfermarkt_national_values.csv")


def md5_url(md5):
    return f"{R2}/files/md5/{md5[:2]}/{md5[2:]}"


def fetch(url):
    req = urllib.request.Request(url, headers={"User-Agent": "Mozilla/5.0"})
    with urllib.request.urlopen(req, timeout=180) as r:
        return r.read()


def dir_listing(dvc_path):
    """Read a raw/*.dvc pointer from GitHub -> fetch its .dir listing from R2."""
    ptr = fetch(f"{GH}/data/raw/{dvc_path}").decode()
    md5 = next(l.split("md5:")[1].strip() for l in ptr.splitlines() if "md5:" in l)
    return json.loads(fetch(md5_url(md5)))


def player_id_from_href(href):
    # "/aaron-martin/profil/spieler/251878" -> 251878
    parts = (href or "").rstrip("/").split("/")
    return parts[-1] if parts and parts[-1].isdigit() else None


def main():
    print("Listing raw sources …", flush=True)
    scraper = {x["relpath"]: x["md5"] for x in dir_listing("transfermarkt-scraper.dvc")}
    api = {x["relpath"]: x["md5"] for x in dir_listing("transfermarkt-api.dvc")}

    # 1) player_id -> country (prefer national_team, else citizenship); note caps.
    country_of = {}
    capped = set()
    for y in YEARS:
        key = f"{y}/players.json.gz"
        if key not in scraper:
            continue
        print(f"players {y} …", flush=True)
        raw = gzip.decompress(fetch(md5_url(scraper[key])))
        for line in io.BytesIO(raw):
            try:
                o = json.loads(line)
            except Exception:
                continue
            pid = player_id_from_href(o.get("href"))
            if not pid:
                continue
            nt = o.get("national_team")
            country = (nt or {}).get("country") if isinstance(nt, dict) else None
            country = country or o.get("citizenship")
            if isinstance(country, list):
                country = country[0] if country else None
            if country:
                country_of[pid] = country
            caps = o.get("international_caps")
            try:
                if caps and int(str(caps).replace(".", "").replace("-", "0") or 0) > 0:
                    capped.add(pid)
            except Exception:
                pass

    print(f"  mapped {len(country_of)} players to a country ({len(capped)} capped)", flush=True)

    # 2) player_id -> sorted [(date, value)] from market-value timelines (union of years).
    timelines = defaultdict(dict)  # pid -> {date: value}
    for y in YEARS:
        key = f"{y}/market_values.json"
        if key not in api:
            continue
        print(f"market_values {y} …", flush=True)
        raw = fetch(md5_url(api[key]))
        for line in io.BytesIO(raw):
            try:
                o = json.loads(line)
            except Exception:
                continue
            pid = str(o.get("player_id") or "")
            lst = (o.get("response") or {}).get("list") or []
            for pt in lst:
                ms, val = pt.get("x"), pt.get("y")
                # Guard placeholder / corrupt epochs (negatives, absurd years).
                if ms is None or val is None or ms <= 0 or ms > 4102444800000:
                    continue
                try:
                    d = datetime.utcfromtimestamp(ms / 1000).date()
                except (ValueError, OSError, OverflowError):
                    continue
                timelines[pid][d] = val

    tl = {pid: sorted(pts.items()) for pid, pts in timelines.items()}
    print(f"  {len(tl)} players with valuation timelines", flush=True)

    def value_asof(pid, d):
        pts = tl.get(pid)
        if not pts:
            return None
        lo, hi, ans = 0, len(pts) - 1, None
        while lo <= hi:
            mid = (lo + hi) // 2
            if pts[mid][0] <= d:
                ans = pts[mid][1]
                lo = mid + 1
            else:
                hi = mid - 1
        return ans

    # players grouped by country (prefer capped internationals)
    by_country = defaultdict(list)
    for pid, c in country_of.items():
        by_country[c].append(pid)

    # 3) monthly snapshots: sum top-N as-of value per country.
    months = []
    y, m = START.year, START.month
    end = date(2026, 7, 1)
    while date(y, m, 1) <= end:
        months.append(date(y, m, 1))
        m += 1
        if m > 12:
            m, y = 1, y + 1

    rows = []
    for country, pids in by_country.items():
        capped_pids = [p for p in pids if p in capped] or pids
        for d in months:
            vals = [v for v in (value_asof(p, d) for p in capped_pids) if v]
            if not vals:
                continue
            vals.sort(reverse=True)
            top = vals[:TOP_N]
            rows.append((country, d.isoformat(), sum(top), len(top)))

    os.makedirs(os.path.dirname(OUT), exist_ok=True)
    with open(OUT, "w") as f:
        f.write("country,as_of_date,squad_value_eur,players_counted\n")
        for r in sorted(rows):
            f.write(f'"{r[0]}",{r[1]},{r[2]},{r[3]}\n')
    print(f"Wrote {len(rows)} rows for {len(by_country)} countries -> {OUT}", flush=True)


if __name__ == "__main__":
    sys.exit(main())
