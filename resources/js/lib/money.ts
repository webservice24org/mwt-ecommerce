// Cache formatters, not prices. The bounded cache preserves locale/currency semantics.
const formatterLimit = 32
const formatters = new Map<string, Intl.NumberFormat>()

export function formatMoney(amount: number, currency = 'BDT', locale = 'en-BD'): string {
    const key = JSON.stringify([locale, currency])
    let formatter = formatters.get(key)
    if (!formatter) {
        formatter = new Intl.NumberFormat(locale, {
            style: 'currency',
            currency,
            minimumFractionDigits: 0,
            maximumFractionDigits: 2,
        })
        if (formatters.size >= formatterLimit) {
            const oldest = formatters.keys().next()
            if (!oldest.done) formatters.delete(oldest.value)
        }
        formatters.set(key, formatter)
    }
    return formatter.format(amount / 100)
}
