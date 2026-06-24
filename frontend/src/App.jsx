import { useEffect, useState, Fragment } from 'react'
import { fetchPrediction, fetchTeams, fetchWorldCup } from './api.js'
import { useI18n } from './i18n/index.jsx'
import TeamCard from './components/TeamCard.jsx'
import Scoreboard from './components/Scoreboard.jsx'
import ResultPanel from './components/ResultPanel.jsx'
import WorldCupStrip from './components/WorldCupStrip.jsx'
import FixturesBoard from './components/FixturesBoard.jsx'
import BracketBoard from './components/BracketBoard.jsx'
import LanguageSwitcher from './components/LanguageSwitcher.jsx'

export default function App() {
  const { t, lang } = useI18n()

  const [tab, setTab] = useState('simulator')
  const [teams, setTeams] = useState([])
  const [wc, setWc] = useState(null)
  const [loadError, setLoadError] = useState(null)

  const [homeCode, setHomeCode] = useState('ARG')
  const [awayCode, setAwayCode] = useState('FRA')
  const [neutral, setNeutral] = useState(true)
  const [knockout, setKnockout] = useState(false)

  const [result, setResult] = useState(null)
  const [predicting, setPredicting] = useState(false)
  const [error, setError] = useState(null)
  const [playKey, setPlayKey] = useState(0)

  useEffect(() => {
    Promise.all([fetchTeams(), fetchWorldCup()])
      .then(([teamsRes, w]) => {
        setTeams(teamsRes.teams)
        setWc(w)
      })
      .catch((e) => setLoadError(e.message))
  }, [])

  async function runSim(opts = {}) {
    const h = opts.home ?? homeCode
    const a = opts.away ?? awayCode
    const n = opts.neutral ?? neutral
    const k = opts.knockout ?? knockout
    if (!h || !a || h === a) {
      setError(t('err.samePick'))
      return
    }
    setPredicting(true)
    setError(null)
    try {
      const r = await fetchPrediction({ home: h, away: a, neutral: n, knockout: k })
      setResult(r)
      setPlayKey((p) => p + 1)
    } catch (e) {
      setError(e.message)
      setResult(null)
    } finally {
      setPredicting(false)
    }
  }

  function pickFixture(h, a) {
    setHomeCode(h)
    setAwayCode(a)
    runSim({ home: h, away: a })
    window.scrollTo({ top: 0, behavior: 'smooth' })
  }

  function swap() {
    setHomeCode(awayCode)
    setAwayCode(homeCode)
    if (result) runSim({ home: awayCode, away: homeCode })
  }

  function toggleNeutral() {
    const v = !neutral
    setNeutral(v)
    if (result) runSim({ neutral: v })
  }

  function toggleKnockout() {
    const v = !knockout
    setKnockout(v)
    if (result) runSim({ knockout: v })
  }

  const m = result?.most_likely_score
  const winner = m ? (m.home > m.away ? 'home' : m.away > m.home ? 'away' : null) : null
  const caption = predicting
    ? t('sim.simulating')
    : result
      ? `${knockout ? t('sim.after90') : t('sim.mostLikely')} · ${Math.round(m.prob * 100)}%`
      : t('sim.awaiting')

  if (loadError) {
    return (
      <div className="shell">
        <p className="notice error">{t('err.unreachable', { msg: loadError })}</p>
      </div>
    )
  }

  if (!teams.length || !wc) {
    return <div className="shell"><p className="notice">{t('common.warming')}</p></div>
  }

  const coverage = wc.coverage
  const matchCount = coverage ? Number(coverage.matches).toLocaleString(lang) : null

  return (
    <div className="shell">
      <header className="masthead">
        <div className="wordmark">
          <b>{t('app.worldCup')} <span className="twentysix">2026</span></b>
          <span className="hosts" title={t('header.hostsTitle')}>🇺🇸🇨🇦🇲🇽</span>
        </div>
        <div className="meta">
          <span className="live-tag"><span className="dot" />{t('header.live')}</span>
          {coverage && (
            <span>{t('header.matches', { count: matchCount, year: coverage.from?.slice(0, 4) })}</span>
          )}
          <LanguageSwitcher />
        </div>
      </header>

      <nav className="tabs" role="tablist">
        <button
          className="tab"
          role="tab"
          aria-selected={tab === 'simulator'}
          onClick={() => setTab('simulator')}
        >
          {t('tab.simulator')}
        </button>
        <button
          className="tab"
          role="tab"
          aria-selected={tab === 'fixtures'}
          onClick={() => setTab('fixtures')}
        >
          {t('tab.fixtures')}
        </button>
        <button
          className="tab"
          role="tab"
          aria-selected={tab === 'bracket'}
          onClick={() => setTab('bracket')}
        >
          {t('tab.bracket')}
        </button>
      </nav>

      {tab === 'fixtures' && <FixturesBoard />}

      {tab === 'bracket' && <BracketBoard />}

      {tab === 'simulator' && (
        <>
      <section className="intro">
        <p className="eyebrow">{t('intro.eyebrow')}</p>
        <h1>
          {t('intro.title').split('\n').map((line, i, arr) => (
            <Fragment key={i}>
              {line}
              {i < arr.length - 1 && <br />}
            </Fragment>
          ))}
        </h1>
        <p>{t('intro.lead', { count: matchCount ?? t('common.manyThousands') })}</p>
      </section>

      <div className="arena">
        <TeamCard
          side="home"
          teams={teams}
          value={homeCode}
          onChange={setHomeCode}
          detail={result?.home}
          isWinner={winner === 'home'}
        />

        <div className="center">
          <Scoreboard
            home={m ? m.home : null}
            away={m ? m.away : null}
            playKey={playKey}
            caption={caption}
          />
          <button
            className={`simulate ${predicting ? 'running' : ''}`}
            onClick={() => runSim()}
            disabled={predicting}
          >
            {t('ctrl.simulate')}
          </button>
          <div className="toggles">
            <button className="toggle" aria-pressed={neutral} onClick={toggleNeutral}>
              {t('ctrl.neutral')}
            </button>
            <button className="toggle" aria-pressed={knockout} onClick={toggleKnockout}>
              {t('ctrl.knockout')}
            </button>
          </div>
          <button className="swap-btn" onClick={swap}>{t('ctrl.swap')}</button>
        </div>

        <TeamCard
          side="away"
          teams={teams}
          value={awayCode}
          onChange={setAwayCode}
          detail={result?.away}
          isWinner={winner === 'away'}
        />
      </div>

      {error && <p className="notice error">{error}</p>}
      {result && <ResultPanel result={result} />}

      <WorldCupStrip wc={wc} onPick={pickFixture} />
        </>
      )}

      <footer>{t('footer.text')}</footer>
    </div>
  )
}
