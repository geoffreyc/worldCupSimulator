import { useI18n } from '../i18n/index.jsx'
import { formatMarketValue } from '../format.js'

// Breakdown of a prediction: outcome split, the five most likely scorelines,
// expected goals and the all-time head-to-head record.
export default function ResultPanel({ result }) {
  const { t } = useI18n()
  const { home, away, outcome, top_scores, expected_goals, head_to_head, knockout, advance, knockout_path } = result
  const hasValue = home.market_value != null || away.market_value != null
  const hasRest = home.rest_days != null || away.rest_days != null

  const pct = (x) => `${Math.round(x * 100)}%`
  const maxProb = Math.max(...top_scores.map((s) => s.prob))

  return (
    <div className="result">
      {knockout && advance ? (
        <div className="card">
          <h3>{t('res.toAdvance')}</h3>
          <div className="probbar">
            <div className="seg home" style={{ width: pct(advance.home) }} />
            <div className="seg away" style={{ width: pct(advance.away) }} />
          </div>
          <div className="prob-legend">
            <span className="home">{home.flag} {home.name} <b>{pct(advance.home)}</b></span>
            <span className="away"><b>{pct(advance.away)}</b> {away.name} {away.flag}</span>
          </div>
          {knockout_path && (
            <div className="ko-path">
              <span>{t('res.decided90')} <b>{pct(knockout_path.regulation)}</b></span>
              <span>{t('res.extraTime')} <b>{pct(knockout_path.extra_time)}</b></span>
              <span>{t('res.penalties')} <b>{pct(knockout_path.penalties)}</b></span>
            </div>
          )}
        </div>
      ) : (
        <div className="card">
          <h3>{t('res.outcome')}</h3>
          <div className="probbar">
            <div className="seg home" style={{ width: pct(outcome.home_win) }} />
            <div className="seg draw" style={{ width: pct(outcome.draw) }} />
            <div className="seg away" style={{ width: pct(outcome.away_win) }} />
          </div>
          <div className="prob-legend">
            <span className="home">{home.flag} {home.name} <b>{pct(outcome.home_win)}</b></span>
            <span>{t('res.draw')} <b>{pct(outcome.draw)}</b></span>
            <span className="away"><b>{pct(outcome.away_win)}</b> {away.name} {away.flag}</span>
          </div>
        </div>
      )}

      <div className="result-grid">
        <div className="card">
          <h3>{t('res.scorelines')}{knockout ? ` · ${t('common.after90')}` : ''}</h3>
          <div className="scorelist">
            {top_scores.map((s, i) => (
              <div className="scoreline" key={i}>
                <span className="sc">{s.home}–{s.away}</span>
                <span className="track">
                  <span className="fill" style={{ width: `${(s.prob / maxProb) * 100}%` }} />
                </span>
                <span className="pc">{(s.prob * 100).toFixed(1)}%</span>
              </div>
            ))}
          </div>
        </div>

        <div className="card">
          <h3>{t('res.readTape')}</h3>
          <div className="statgrid">
            <div className="stat">
              <div className="k">{t('res.xg')}</div>
              <div className="v">
                {expected_goals.home} <small>–</small> {expected_goals.away}
              </div>
            </div>
            <div className="stat">
              <div className="k">{t('res.h2h')}</div>
              <div className="h2h">
                <span className="w">{head_to_head.home_wins}</span>
                <span className="sep">·</span>
                <span className="d">{head_to_head.draws}</span>
                <span className="sep">·</span>
                <span className="a">{head_to_head.away_wins}</span>
              </div>
            </div>
            <div className="stat">
              <div className="k">{t('res.power', { name: home.name })}</div>
              <div className="v">{home.power}</div>
            </div>
            <div className="stat">
              <div className="k">{t('res.power', { name: away.name })}</div>
              <div className="v">{away.power}</div>
            </div>
            {hasValue && (
              <div className="stat">
                <div className="k">{t('res.squadValue')}</div>
                <div className="v">
                  {formatMarketValue(home.market_value) ?? '—'} <small>–</small> {formatMarketValue(away.market_value) ?? '—'}
                </div>
              </div>
            )}
            {hasRest && (
              <div className="stat">
                <div className="k">{t('res.rest')}</div>
                <div className="v">
                  {home.rest_days ?? '—'}{t('res.restUnit')} <small>–</small> {away.rest_days ?? '—'}{t('res.restUnit')}
                </div>
              </div>
            )}
          </div>
        </div>
      </div>
    </div>
  )
}
