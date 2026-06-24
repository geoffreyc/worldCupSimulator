import { createContext, useCallback, useContext, useEffect, useState } from 'react'
import en from './en.js'
import fr from './fr.js'

// Register a language here to add it everywhere (switcher + lookups).
export const LOCALES = {
  en: { name: 'English', dict: en },
  fr: { name: 'Français', dict: fr },
}

const STORAGE_KEY = 'wc26.lang'
const I18nContext = createContext(null)

function detectInitial() {
  try {
    const saved = localStorage.getItem(STORAGE_KEY)
    if (saved && LOCALES[saved]) return saved
  } catch {
    /* localStorage unavailable */
  }
  const nav = (navigator.language || 'en').slice(0, 2)
  return LOCALES[nav] ? nav : 'en'
}

export function I18nProvider({ children }) {
  const [lang, setLangState] = useState(detectInitial)

  useEffect(() => {
    document.documentElement.lang = lang
  }, [lang])

  const setLang = useCallback((next) => {
    if (!LOCALES[next]) return
    try {
      localStorage.setItem(STORAGE_KEY, next)
    } catch {
      /* ignore */
    }
    setLangState(next)
  }, [])

  // t(key, vars) — looks up the active language, falls back to English, then
  // the key itself; interpolates {placeholders}.
  const t = useCallback(
    (key, vars) => {
      let str = LOCALES[lang].dict[key] ?? LOCALES.en.dict[key] ?? key
      if (vars) {
        for (const name in vars) {
          str = str.replaceAll(`{${name}}`, vars[name])
        }
      }
      return str
    },
    [lang],
  )

  return (
    <I18nContext.Provider value={{ lang, setLang, t, locales: LOCALES }}>
      {children}
    </I18nContext.Provider>
  )
}

export function useI18n() {
  const ctx = useContext(I18nContext)
  if (!ctx) throw new Error('useI18n must be used within I18nProvider')
  return ctx
}
