import { useEffect, useState } from 'react'
import { fetchWorldCupFixtures } from '../api.js'
import { useI18n } from '../i18n/index.jsx'
import ResultPanel from './ResultPanel.jsx'

// The "Group Fixtures" tab: every group match, grouped by date, each simulated
// point-in-time (only data before kickoff) with actual vs predicted where played.
export default function FixturesBoard() {
  const { t, lang } = useI18n()
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)

  useEffect(() => {
    fetchWorldCupFixtures()
      .then(setData)
      .catch((e) => setError(e.message))
  }, [])

  if (error) return <p className="notice error">{t('err.unreachable', { msg: error })}</p>
  if (!data) return <p className="notice">{t('common.warming')}</p>

  const dateFmt = new Intl.DateTimeFormat(lang, {
    weekday: 'short',
    day: 'numeric',
    month: 'long',
  })

  return (
    <section className="fixtures-board">
      <div className="fb-intro">
        <h2>{t('app.worldCup')} <span className="twentysix">2026</span> · {t('fixtures.title')}</h2>
        <p>{t('fixtures.lead')}</p>
      </div>

      {data.fixtures_by_date.length === 0 && <p className="notice">{t('fixtures.empty')}</p>}

      {data.fixtures_by_date.length > 0 && (
        <SummaryBox buckets={data.fixtures_by_date} calibration={data.calibration} t={t} />
      )}

      {data.fixtures_by_date.map((bucket, i) => (
        <div className="fb-day" key={bucket.date ?? `unscheduled-${i}`}>
          <div className="fb-day-head">
            <span className="fb-date">
              {bucket.date ? dateFmt.format(new Date(`${bucket.date}T00:00:00`)) : t('fixtures.unscheduled')}
            </span>
            {bucket.matchday && (
              <span className="fb-md">{t('fixtures.matchday', { n: bucket.matchday })}</span>
            )}
          </div>

          <div className="fb-rows">
            {bucket.fixtures.map((f) => (
              <FixtureRow key={f.id} f={f} t={t} />
            ))}
          </div>
        </div>
      ))}
    </section>
  )
}

function outcome(home, away) {
  if (home == null || away == null) return null
  return home > away ? 'home' : away > home ? 'away' : 'draw'
}

// Tally model performance across every played fixture in the tab.
function summarize(buckets) {
  let played = 0, perfect = 0, correct = 0, wrong = 0, predGoals = 0, actGoals = 0
  for (const b of buckets) {
    for (const f of b.fixtures) {
      const a = f.actual
      if (!a?.played || !f.predicted) continue
      played++
      const p = f.predicted.most_likely_score
      const eg = f.predicted.expected_goals
      if (p.home === a.home && p.away === a.away) perfect++
      if (outcome(p.home, p.away) === outcome(a.home, a.away)) correct++
      else wrong++
      predGoals += eg.home + eg.away
      actGoals += a.home + a.away
    }
  }
  return { played, perfect, correct, wrong, predGoals, actGoals }
}

function CalibrationLine({ calibration, t }) {
  if (!calibration) return null
  return (
    <p className="fb-sum-cal">
      {t('fixtures.summary.calibration', {
        date: calibration.tuned_at,
        accBefore: Math.round(calibration.accuracy_before * 100),
        accAfter: Math.round(calibration.accuracy_after * 100),
        rpsBefore: calibration.rps_before.toFixed(3),
        rpsAfter: calibration.rps_after.toFixed(3),
        n: calibration.matches,
      })}
    </p>
  )
}

function SummaryBox({ buckets, calibration, t }) {
  const s = summarize(buckets)

  if (s.played === 0) {
    return (
      <div className="fb-summary">
        <p className="fb-sum-none">{t('fixtures.summary.none')}</p>
        <CalibrationLine calibration={calibration} t={t} />
      </div>
    )
  }

  const pct = (n) => Math.round((n / s.played) * 100)
  const predPg = s.predGoals / s.played
  const actPg = s.actGoals / s.played
  const bias = predPg - actPg

  const goalKey =
    Math.abs(bias) < 0.2 ? 'fixtures.summary.goalsSpot'
      : bias > 0 ? 'fixtures.summary.goalsOver'
        : 'fixtures.summary.goalsUnder'

  return (
    <div className="fb-summary">
      <div className="fb-sum-counts">
        <div className="fb-stat perfect">
          <span className="num">{s.perfect}</span>
          <span className="lbl">🏆 {t('fixtures.summary.perfect')}</span>
        </div>
        <div className="fb-stat correct">
          <span className="num">{s.correct}</span>
          <span className="lbl">✓ {t('fixtures.summary.correct')}</span>
        </div>
        <div className="fb-stat wrong">
          <span className="num">{s.wrong}</span>
          <span className="lbl">✕ {t('fixtures.summary.wrong')}</span>
        </div>
        <div className="fb-stat played">
          <span className="num">{s.played}</span>
          <span className="lbl">{t('fixtures.summary.played')}</span>
        </div>
      </div>
      <p className="fb-sum-text">
        {t('fixtures.summary.accuracy', { pct: pct(s.correct), exactPct: pct(s.perfect) })}{' '}
        {t(goalKey, { pred: predPg.toFixed(1), actual: actPg.toFixed(1) })}
      </p>
      <CalibrationLine calibration={calibration} t={t} />
    </div>
  )
}

// Shape a fixture's prediction into the payload ResultPanel expects.
function buildResult(f) {
  const p = f.predicted
  return {
    home: { name: f.home.name, flag: f.home.flag, power: p.power.home, market_value: p.market_value?.home, rest_days: p.rest?.home },
    away: { name: f.away.name, flag: f.away.flag, power: p.power.away, market_value: p.market_value?.away, rest_days: p.rest?.away },
    outcome: p.outcome,
    top_scores: p.top_scores,
    expected_goals: p.expected_goals,
    head_to_head: p.head_to_head,
    knockout: false,
  }
}

function FixtureRow({ f, t }) {
  const [open, setOpen] = useState(false)
  const expandable = !!f.predicted

  const pred = f.predicted?.most_likely_score
  const act = f.actual?.played ? f.actual : null

  const predOutcome = pred ? outcome(pred.home, pred.away) : null
  const actOutcome = act ? outcome(act.home, act.away) : null
  const hit = act && predOutcome != null ? predOutcome === actOutcome : null
  // Exact scoreline nailed — a cut above merely calling the outcome.
  const exact = act && pred ? pred.home === act.home && pred.away === act.away : false

  const toggle = () => expandable && setOpen((o) => !o)

  return (
    <div className="fb-item">
      <div
        className={`fb-row${act ? ' played' : ''}${expandable ? ' expandable' : ''}${open ? ' open' : ''}`}
        data-group={f.group}
        role={expandable ? 'button' : undefined}
        tabIndex={expandable ? 0 : undefined}
        aria-expanded={expandable ? open : undefined}
        onClick={toggle}
        onKeyDown={(e) => {
          if (expandable && (e.key === 'Enter' || e.key === ' ')) {
            e.preventDefault()
            toggle()
          }
        }}
      >
        <span className="fb-group">{f.group}</span>

        <div className="fb-team home">
          <span className="flag">{f.home.flag}</span>
          <span className="code">{f.home.code}</span>
        </div>

        <div className="fb-scores">
          <div className={`fb-pred out-${predOutcome ?? 'na'}`} title={t('fixtures.predicted')}>
            <span className="lbl">{t('fixtures.predicted')}</span>
            <span className="score">{pred ? `${pred.home}–${pred.away}` : '–'}</span>
          </div>
          {act ? (
            <div className={`fb-actual out-${actOutcome}`} title={t('fixtures.actual')}>
              <span className="lbl">{t('fixtures.actual')}</span>
              <span className="score">{act.home}–{act.away}</span>
              {hit != null && (
                <span
                  className={`verdict ${exact ? 'exact' : hit ? 'ok' : 'miss'}`}
                  title={exact ? t('fixtures.exact') : hit ? t('fixtures.correct') : t('fixtures.missed')}
                >
                  {exact ? '🏆' : hit ? '✓' : '✕'}
                </span>
              )}
            </div>
          ) : (
            <div className="fb-pending">{t('fixtures.notPlayed')}</div>
          )}
        </div>

        <div className="fb-team away">
          <span className="code">{f.away.code}</span>
          <span className="flag">{f.away.flag}</span>
        </div>

        <span className="fb-caret" aria-hidden="true">{expandable ? (open ? '▴' : '▾') : ''}</span>
      </div>

      {open && expandable && (
        <div className="fb-expand">
          <ResultPanel result={buildResult(f)} />
        </div>
      )}
    </div>
  )
}
