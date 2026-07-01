import TeamPicker from './TeamPicker.jsx'
import { useI18n } from '../i18n/index.jsx'
import { formatMarketValue } from '../format.js'

// One side of the matchup: a picker plus the chosen nation's identity and
// (once a prediction has run) its recent form and current streak.
export default function TeamCard({ side, teams, value, onChange, detail, isWinner }) {
  const { t } = useI18n()
  const team = teams.find((tm) => tm.code === value)

  return (
    <section className={`team-card team-card--${side} ${isWinner ? 'is-winner' : ''}`}>
      <span className="side-label">{t(`side.${side}`)}</span>
      <TeamPicker
        teams={teams}
        value={value}
        onChange={onChange}
        placeholder={t(side === 'home' ? 'team.chooseHome' : 'team.chooseAway')}
      />

      {team ? (
        <>
          <div className="flag" aria-hidden="true">{team.flag || '🏳️'}</div>
          <div className="team-name">{team.name}</div>
          <div className="statline">
            {team.fifa_rank && <span className="rank">{t('team.fifa', { rank: team.fifa_rank })}</span>}
            <span>Elo <b>{team.elo}</b></span>
            {team.market_value != null && (
              <span>{t('team.squad')} <b>{formatMarketValue(team.market_value)}</b></span>
            )}
          </div>
          {detail?.form && (
            <div className="form-pills">
              <span className="label">{t('team.form')}</span>
              {detail.form.recent.map((r, i) => (
                <span key={i} className={`pill pill--${r}`}>{t(`pill.${r}`)}</span>
              ))}
            </div>
          )}
          {detail?.form?.streak_len > 0 && (
            <div className="streak">
              <b>{t(`team.streak${detail.form.streak_type}`, { n: detail.form.streak_len })}</b>
            </div>
          )}
        </>
      ) : (
        <>
          <div className="flag" aria-hidden="true">🏟️</div>
          <div className="team-name placeholder-name">{t('team.select')}</div>
        </>
      )}
    </section>
  )
}
