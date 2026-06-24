import { useEffect, useRef, useState } from 'react'
import { useI18n } from '../i18n/index.jsx'

// The signature moment: a stadium split-flap board. On each simulation the two
// digits shuffle through values, then settle on the predicted scoreline.
export default function Scoreboard({ home, away, playKey, caption }) {
  const { t } = useI18n()
  const [h, setH] = useState('–')
  const [a, setA] = useState('–')
  const [flipping, setFlipping] = useState(false)
  const timer = useRef(null)

  useEffect(() => {
    if (playKey === 0 || home == null || away == null) return

    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches
    if (reduce) {
      setH(home)
      setA(away)
      return
    }

    let tick = 0
    const ticks = 11
    setFlipping(true)
    timer.current = setInterval(() => {
      tick += 1
      if (tick < ticks) {
        setH(Math.floor(Math.random() * 5))
        setA(Math.floor(Math.random() * 5))
      } else {
        setH(home)
        setA(away)
        setFlipping(false)
        clearInterval(timer.current)
      }
    }, 70)

    return () => clearInterval(timer.current)
  }, [playKey, home, away])

  return (
    <div className="center-board">
      <div className="scoreboard" role="img" aria-label={t('scoreboard.aria', { h, a })}>
        <div className={`flap is-home ${flipping ? 'flipping' : ''}`}>{h}</div>
        <div className="colon">:</div>
        <div className={`flap is-away ${flipping ? 'flipping' : ''}`}>{a}</div>
      </div>
      <div className="score-caption">{caption}</div>
    </div>
  )
}
