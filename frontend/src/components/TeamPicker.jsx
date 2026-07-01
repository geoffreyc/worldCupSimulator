import { useEffect, useMemo, useRef, useState } from 'react'
import { useI18n } from '../i18n/index.jsx'
import { formatMarketValue } from '../format.js'

// Searchable team selector. Shows the chosen team's name when closed; on focus
// it opens a filterable list (World Cup 2026 sides float to the top).
export default function TeamPicker({ teams, value, onChange, placeholder }) {
  const { t } = useI18n()
  const [open, setOpen] = useState(false)
  const [query, setQuery] = useState('')
  const [active, setActive] = useState(0)
  const boxRef = useRef(null)

  const selected = teams.find((t) => t.code === value)

  const filtered = useMemo(() => {
    const q = query.trim().toLowerCase()
    const matches = q
      ? teams.filter((t) => t.name.toLowerCase().includes(q) || (t.code || '').toLowerCase().includes(q))
      : teams
    return [...matches]
      .sort((a, b) => Number(b.wc2026) - Number(a.wc2026))
      .slice(0, 40)
  }, [teams, query])

  useEffect(() => {
    function onDoc(e) {
      if (boxRef.current && !boxRef.current.contains(e.target)) setOpen(false)
    }
    document.addEventListener('mousedown', onDoc)
    return () => document.removeEventListener('mousedown', onDoc)
  }, [])

  function choose(team) {
    onChange(team.code)
    setQuery('')
    setOpen(false)
  }

  function onKeyDown(e) {
    if (!open) return
    if (e.key === 'ArrowDown') {
      e.preventDefault()
      setActive((a) => Math.min(a + 1, filtered.length - 1))
    } else if (e.key === 'ArrowUp') {
      e.preventDefault()
      setActive((a) => Math.max(a - 1, 0))
    } else if (e.key === 'Enter' && filtered[active]) {
      e.preventDefault()
      choose(filtered[active])
    } else if (e.key === 'Escape') {
      setOpen(false)
    }
  }

  return (
    <div className="picker" ref={boxRef}>
      <input
        className="picker-input"
        placeholder={placeholder}
        value={open ? query : selected ? `${selected.flag} ${selected.name}` : ''}
        onChange={(e) => {
          setQuery(e.target.value)
          setActive(0)
          setOpen(true)
        }}
        onFocus={() => setOpen(true)}
        onKeyDown={onKeyDown}
        aria-label={placeholder}
      />
      {open && (
        <ul className="picker-list" role="listbox">
          {filtered.map((t, i) => (
            <li
              key={t.code || t.name}
              className={i === active ? 'active' : ''}
              onMouseEnter={() => setActive(i)}
              onMouseDown={(e) => {
                e.preventDefault()
                choose(t)
              }}
              role="option"
              aria-selected={t.code === value}
            >
              <span className="flag">{t.flag || '🏳️'}</span>
              <span>{t.name}</span>
              {t.wc2026 && <span className="wc-dot" title="World Cup 2026" />}
              {t.market_value != null && <span className="mv">{formatMarketValue(t.market_value)}</span>}
              <span className="rk">{t.fifa_rank ? `#${t.fifa_rank}` : `${t.elo}`}</span>
            </li>
          ))}
          {filtered.length === 0 && <li className="rk">{t('picker.noMatch', { query })}</li>}
        </ul>
      )}
    </div>
  )
}
