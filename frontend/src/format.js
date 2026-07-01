// Compact EUR squad-market-value label, e.g. 1730000000 -> "€1.73bn", 575000000 -> "€575m".
export function formatMarketValue(eur) {
  if (eur == null) return null
  if (eur >= 1e9) return `€${(eur / 1e9).toFixed(2).replace(/\.?0+$/, '')}bn`
  if (eur >= 1e6) return `€${Math.round(eur / 1e6)}m`
  return `€${Math.round(eur / 1e3)}k`
}
