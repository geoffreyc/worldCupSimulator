// Thin client over the Laravel JSON API. All modelling happens server-side;
// the frontend only fetches and renders.

async function getJson(url) {
  const res = await fetch(url, { headers: { Accept: 'application/json' } })
  const body = await res.json().catch(() => ({}))
  if (!res.ok) {
    throw new Error(body.message || `Request failed (${res.status})`)
  }
  return body
}

export const fetchTeams = () => getJson('/api/teams')

export const fetchWorldCup = () => getJson('/api/wc2026')

export const fetchWorldCupFixtures = () => getJson('/api/wc2026/fixtures')

export const fetchWorldCupBracket = () => getJson('/api/wc2026/bracket')

export function fetchPrediction({ home, away, neutral, knockout }) {
  const params = new URLSearchParams({
    home,
    away,
    neutral: neutral ? '1' : '0',
    knockout: knockout ? '1' : '0',
  })
  return getJson(`/api/predict?${params.toString()}`)
}
