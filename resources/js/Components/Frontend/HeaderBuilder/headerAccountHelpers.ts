export function resolveGuestAccountUrl(value: string, fallback: string): string {
    const normalized = value.trim()

    return normalized === '' || normalized === '#' ? fallback : normalized
}

export function accountInitials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean)

    if (parts.length === 0) {
        return '?'
    }

    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase()
    }

    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase()
}
