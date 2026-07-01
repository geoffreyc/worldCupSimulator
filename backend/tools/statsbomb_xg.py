#!/usr/bin/env python3
"""
Build a match-level xG table from the FREE StatsBomb Open Data (github.com/
statsbomb/open-data), for the men's international tournaments it covers:
World Cup 2018 & 2022, Euro 2020 & 2024. ~230 matches.

For each match, sum every shot's `shot.statsbomb_xg` per team -> home_xg/away_xg.

Output: backend/database/data/statsbomb_xg.csv
        columns: date,home_team,away_team,home_xg,away_xg

Heavy: fetches one event file (~1-2 MB) per match.
Run: python3 backend/tools/statsbomb_xg.py
"""
import csv
import json
import os
import urllib.request

BASE = "https://raw.githubusercontent.com/statsbomb/open-data/master/data"
# (competition_id, season_id) for the men's senior international tournaments.
COMPS = [(43, 3), (43, 106), (55, 43), (55, 282)]
OUT = os.path.join(os.path.dirname(__file__), "..", "database", "data", "statsbomb_xg.csv")


def fetch_json(url):
    req = urllib.request.Request(url, headers={"User-Agent": "Mozilla/5.0"})
    with urllib.request.urlopen(req, timeout=180) as r:
        return json.loads(r.read())


def main():
    rows = []
    for comp, season in COMPS:
        matches = fetch_json(f"{BASE}/matches/{comp}/{season}.json")
        print(f"comp {comp} season {season}: {len(matches)} matches", flush=True)
        for m in matches:
            mid = m["match_id"]
            home = m["home_team"]["home_team_name"]
            away = m["away_team"]["away_team_name"]
            date = m["match_date"]
            try:
                events = fetch_json(f"{BASE}/events/{mid}.json")
            except Exception as e:
                print(f"  skip {mid} ({home} v {away}): {e}", flush=True)
                continue
            xg = {home: 0.0, away: 0.0}
            for ev in events:
                if ev.get("type", {}).get("name") == "Shot":
                    team = ev.get("team", {}).get("name")
                    val = ev.get("shot", {}).get("statsbomb_xg")
                    if team in xg and val is not None:
                        xg[team] += val
            rows.append((date, home, away, round(xg[home], 3), round(xg[away], 3)))

    rows.sort()
    os.makedirs(os.path.dirname(OUT), exist_ok=True)
    with open(OUT, "w", newline="") as f:
        w = csv.writer(f)
        w.writerow(["date", "home_team", "away_team", "home_xg", "away_xg"])
        w.writerows(rows)
    print(f"Wrote {len(rows)} matches with xG -> {OUT}", flush=True)


if __name__ == "__main__":
    main()
