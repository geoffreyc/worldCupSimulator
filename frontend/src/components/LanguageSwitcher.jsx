import { useI18n } from '../i18n/index.jsx'

// Segmented EN / FR control. Renders one button per registered locale, so
// adding a language to LOCALES adds it here automatically.
export default function LanguageSwitcher() {
  const { lang, setLang, locales, t } = useI18n()

  return (
    <div className="lang-switch" role="group" aria-label={t('lang.label')}>
      {Object.keys(locales).map((code) => (
        <button
          key={code}
          type="button"
          className={`lang-btn ${code === lang ? 'active' : ''}`}
          aria-pressed={code === lang}
          title={locales[code].name}
          onClick={() => setLang(code)}
        >
          {code.toUpperCase()}
        </button>
      ))}
    </div>
  )
}
