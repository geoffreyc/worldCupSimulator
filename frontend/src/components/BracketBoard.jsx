import { useEffect, useMemo, useRef, useState } from 'react'
import { fetchWorldCupBracket } from '../api.js'
import { useI18n } from '../i18n/index.jsx'
import ResultPanel from './ResultPanel.jsx'

// The "Final Bracket" tab: the full knockout tree projected from group standings
// (real results where played, model forecasts elsewhere). Every tie is predicted
// point-in-time under knockout rules; played ties show the real result and
// propagate their real winner, so the bracket redraws as the tournament unfolds.
export default function BracketBoard() {
  const { t, lang } = useI18n()
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  const [selected, setSelected] = useState(null)
  const detailRef = useRef(null)

  useEffect(() => {
    fetchWorldCupBracket()
      .then(setData)
      .catch((e) => setError(e.message))
  }, [])

  // The detail panel renders below the whole tree; scroll it into view on click.
  useEffect(() => {
    if (selected) detailRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }, [selected])

  if (error) return <p className="notice error">{t('err.unreachable', { msg: error })}</p>
  if (!data) return <p className="notice">{t('common.warming')}</p>

  const treeRounds = data.rounds.filter((r) => r.key !== 'third')
  const third = data.rounds.find((r) => r.key === 'third')
  const thirdMatch = third?.matches?.[0] ?? null

  const open = (m) => setSelected(m)

  return (
    <section className="bracket-board">
      <div className="fb-intro">
        <h2>{t('app.worldCup')} <span className="twentysix">2026</span> · {t('bracket.title')}</h2>
        <p>{t('bracket.lead')}</p>
      </div>

      <BracketSummary data={data} t={t} />

      <div className="bm-scroll">
        <div className="bm-tree">
          {treeRounds.map((round) => (
            <div className="bm-col" key={round.key} data-round={round.key}>
              <div className="bm-col-head">{roundName(round.key, round.name, t)}</div>
              <div className="bm-col-body">
                {round.matches.map((m) => (
                  <MatchCard
                    key={m.match}
                    m={m}
                    t={t}
                    selected={selected?.match === m.match}
                    onClick={() => open(m)}
                  />
                ))}
              </div>
            </div>
          ))}
        </div>
      </div>

      {thirdMatch && (
        <div className="bm-third">
          <div className="bm-col-head">{roundName('third', third.name, t)}</div>
          <MatchCard
            m={thirdMatch}
            t={t}
            selected={selected?.match === thirdMatch.match}
            onClick={() => open(thirdMatch)}
          />
        </div>
      )}

      {selected ? (
        <div ref={detailRef}>
          <MatchDetail m={selected} t={t} />
        </div>
      ) : (
        <p className="bm-hint">{t('bracket.selectHint')}</p>
      )}

      <ThirdPlaceRace race={data.third_place_race} t={t} lang={lang} />
      <GroupTables groups={data.groups} t={t} />
    </section>
  )
}

function roundName(key, fallback, t) {
  const k = `bracket.round.${key}`
  const s = t(k)
  return s === k ? fallback : s
}

function sideOutcome(score) {
  if (!score) return null
  return score.home > score.away ? 'home' : score.away > score.home ? 'away' : 'draw'
}

// Compact card: two teams, the predicted scoreline, and (where played) the real
// score with a verdict. The advancing side is highlighted.
function MatchCard({ m, t, selected, onClick }) {
  const pred = m.predicted?.most_likely_score
  const act = m.actual?.played ? m.actual : null
  const projected = !m.teams_decided

  // Verdict (knockout): right advancer = ✓, wrong = ✕, exact 90' score = 🏆.
  let verdict = null
  if (act && m.predicted) {
    const exact = pred && pred.home === act.home && pred.away === act.away
    const hit = m.predicted.winner === act.winner
    verdict = exact ? 'exact' : hit ? 'ok' : 'miss'
  }

  return (
    <button
      type="button"
      className={`bm-match${projected ? ' projected' : ''}${act ? ' played' : ''}${selected ? ' selected' : ''}`}
      onClick={onClick}
      aria-pressed={selected}
    >
      <TeamLine
        side="home"
        team={m.home}
        win={m.winner === 'home'}
        pred={pred?.home}
        act={act?.home}
        t={t}
      />
      <TeamLine
        side="away"
        team={m.away}
        win={m.winner === 'away'}
        pred={pred?.away}
        act={act?.away}
        t={t}
      />
      <div className="bm-foot">
        <span className="bm-tag">{m.match}</span>
        {act ? (
          <span className={`verdict ${verdict}`}>
            {verdict === 'exact' ? '🏆' : verdict === 'ok' ? '✓' : '✕'}
          </span>
        ) : projected ? (
          <span className="bm-proj">{t('bracket.projected')}</span>
        ) : (
          <span className="bm-adv">{advanceLabel(m)}</span>
        )}
      </div>
    </button>
  )
}

function advanceLabel(m) {
  const a = m.predicted?.advance
  if (!a) return ''
  const p = Math.round(Math.max(a.home, a.away) * 100)
  return `${p}%`
}

function TeamLine({ side, team, win, pred, act, t }) {
  const known = team?.decided
  const label = team?.code ?? '—'
  return (
    <div className={`bm-team ${side}${win ? ' win' : ''}`}>
      <span className="flag">{team?.flag ?? '🏳️'}</span>
      <span className={`code${known ? '' : ' tentative'}`} title={team?.name}>{label}</span>
      <span className="bm-goals">
        <span className="pred">{pred ?? '–'}</span>
        {act != null && <span className="act">{act}</span>}
      </span>
    </div>
  )
}

function MatchDetail({ m, t }) {
  const result = useMemo(() => buildResult(m), [m])
  const date = m.date
    ? new Intl.DateTimeFormat(undefined, { day: 'numeric', month: 'short' }).format(new Date(`${m.date}T00:00:00`))
    : null

  return (
    <div className="bm-detail">
      <div className="bm-detail-head">
        <span className="bm-detail-teams">
          {m.home.flag} {m.home.name} <em>{t('common.vs')}</em> {m.away.name} {m.away.flag}
        </span>
        {date && <span className="bm-detail-date">{date}</span>}
      </div>
      {m.actual?.played && (
        <p className="bm-detail-actual">
          {t('fixtures.actual')}: <b>{m.home.code} {m.actual.home}–{m.actual.away} {m.away.code}</b>
          {m.actual.winner && (
            <> · {t('bracket.advanced', { team: (m.actual.winner === 'home' ? m.home : m.away).name })}</>
          )}
        </p>
      )}
      <ResultPanel result={result} />
    </div>
  )
}

function buildResult(m) {
  const p = m.predicted
  return {
    home: { name: m.home.name, flag: m.home.flag, power: p.power.home, market_value: p.market_value?.home, rest_days: p.rest?.home },
    away: { name: m.away.name, flag: m.away.flag, power: p.power.away, market_value: p.market_value?.away, rest_days: p.rest?.away },
    outcome: p.outcome,
    top_scores: p.top_scores,
    expected_goals: p.expected_goals,
    head_to_head: p.head_to_head,
    knockout: true,
    advance: p.advance,
    knockout_path: p.knockout_path,
  }
}

// Model report card across played knockout ties + the projected champion.
function BracketSummary({ data, t }) {
  let played = 0
  let correct = 0
  let exact = 0
  for (const round of data.rounds) {
    for (const m of round.matches) {
      const a = m.actual
      if (!a?.played || !m.predicted) continue
      played++
      if (m.predicted.winner === a.winner) correct++
      const p = m.predicted.most_likely_score
      if (p && p.home === a.home && p.away === a.away) exact++
    }
  }

  const champ = data.champion
  return (
    <div className="bm-summary">
      <div className="bm-champ">
        <span className="bm-champ-lbl">
          {champ?.decided ? t('bracket.champion') : t('bracket.projectedChampion')}
        </span>
        {champ ? (
          <span className="bm-champ-team">
            <span className="flag">{champ.flag}</span> {champ.name}
            <span className="trophy">🏆</span>
          </span>
        ) : (
          <span className="bm-champ-team muted">{t('bracket.tbd')}</span>
        )}
      </div>
      {played > 0 && (
        <p className="bm-record">{t('bracket.record', { correct, played, exact })}</p>
      )}
      {data.calibration && (
        <p className="fb-sum-cal">
          {t('fixtures.summary.calibration', {
            date: data.calibration.tuned_at,
            accBefore: Math.round(data.calibration.accuracy_before * 100),
            accAfter: Math.round(data.calibration.accuracy_after * 100),
            rpsBefore: data.calibration.rps_before.toFixed(3),
            rpsAfter: data.calibration.rps_after.toFixed(3),
            n: data.calibration.matches,
          })}
        </p>
      )}
    </div>
  )
}

function ThirdPlaceRace({ race, t, lang }) {
  if (!race?.length) return null
  return (
    <div className="bm-thirds">
      <h3>{t('bracket.thirdRace')}</h3>
      <div className="bm-thirds-grid">
        {race.map((r) => (
          <div className={`bm-third-chip${r.qualified ? ' in' : ' out'}`} key={r.letter}>
            <span className="rk">{r.rank}</span>
            <span className="flag">{r.flag}</span>
            <span className="code">{r.code}</span>
            <span className="grp">{r.letter}</span>
            <span className="pts">{r.pts}{t('bracket.ptsAbbr')} · {r.gd > 0 ? `+${r.gd}` : r.gd}</span>
            <span className="tag">{r.qualified ? t('bracket.qualified') : t('bracket.out')}</span>
          </div>
        ))}
      </div>
    </div>
  )
}

function GroupTables({ groups, t }) {
  if (!groups?.length) return null
  return (
    <div className="bm-groups">
      <h3>{t('bracket.groupsHeading')}</h3>
      <div className="bm-groups-grid">
        {groups.map((g) => (
          <div className="bm-group" key={g.letter}>
            <div className="bm-group-head">
              <span>{t('wc.group')} {g.letter}</span>
              {g.complete && <span className="bm-final-tag">✓</span>}
            </div>
            <table>
              <thead>
                <tr>
                  <th />
                  <th className="num">{t('bracket.col.pl')}</th>
                  <th className="num">{t('bracket.col.gd')}</th>
                  <th className="num">{t('bracket.col.pts')}</th>
                </tr>
              </thead>
              <tbody>
                {g.standings.map((row) => (
                  <tr key={row.code} className={`st-${row.status}`}>
                    <td className="team">
                      <span className="flag">{row.flag}</span>
                      <span className="code">{row.code}</span>
                    </td>
                    <td className="num">{row.played}</td>
                    <td className="num">{row.gd > 0 ? `+${row.gd}` : row.gd}</td>
                    <td className="num pts">{row.pts}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ))}
      </div>
    </div>
  )
}
