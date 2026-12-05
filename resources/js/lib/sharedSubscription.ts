// One underlying subscription while at least one consumer is mounted.
// Each subscription owns its cleanup; delivery uses a snapshot so new listeners
// are not called for an event already in progress. No event state is retained.
export function createSharedSubscription<T>(attach: (emit: (value: T) => void) => () => void) {
    const listeners = new Set<(value: T) => void>()
    let detach: (() => void) | undefined

    return (listener: (value: T) => void): (() => void) => {
        const entry = (value: T) => listener(value)
        listeners.add(entry)
        if (!detach) {
            try {
                detach = attach(value => {
                    for (const current of [...listeners]) {
                        if (listeners.has(current)) current(value)
                    }
                })
            } catch (error) {
                listeners.delete(entry)
                throw error
            }
        }
        return () => {
            if (!listeners.delete(entry)) return
            if (listeners.size === 0) {
                const cleanup = detach
                detach = undefined
                cleanup?.()
            }
        }
    }
}
