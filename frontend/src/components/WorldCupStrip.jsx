import { useState } from 'react'
import { useI18n } from '../i18n/index.jsx'

// Pull a real World Cup 2026 group fixture straight into the engine.
export default function WorldCupStrip({ wc, onPick }) {
  const { t } = useI18n()
  const [letter, setLetter] = useState(wc.groups[0]?.letter ?? 'A')
  const group = wc.groups.find((g) => g.letter === letter) ?? wc.groups[0]

  return (
    <section className="wc-strip">
      <div className="head">
        <h2>{t('app.worldCup')} <span className="twentysix">2026</span> · {t('wc.groupFixtures')}</h2>
        <div className="wc-controls">
          <label className="eyebrow" htmlFor="group-select" style={{ margin: 0 }}>{t('wc.group')}</label>
          <select
            id="group-select"
            value={letter}
            onChange={(e) => setLetter(e.target.value)}
          >
            {wc.groups.map((g) => (
              <option key={g.letter} value={g.letter}>
                {t('wc.groupOption', { letter: g.letter, codes: g.teams.map((tm) => tm.code).join(' · ') })}
              </option>
            ))}
          </select>
        </div>
      </div>

      <div className="fixtures">
        {group.fixtures.map((f, i) => (
          <button className="fixture" key={i} onClick={() => onPick(f.home, f.away)}>
            <span className="flag">{f.home_flag}</span>
            <span>{f.home}</span>
            <span className="v">{t('common.vs')}</span>
            <span>{f.away}</span>
            <span className="flag">{f.away_flag}</span>
          </button>
        ))}
      </div>
    </section>
  )
}
