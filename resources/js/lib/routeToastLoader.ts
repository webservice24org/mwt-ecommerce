// The application keeps one notification host after its first use. Fresh
// Frontend pages have no notification producers in the reviewed source graph.
// Every other page retains the original notification runtime before rendering.
export function createRouteToastLoader<T>(load: () => Promise<{ default: T }>) {
    let value: T | null = null
    let pending: Promise<void> | null = null
    const listeners = new Set<() => void>()

    function subscribe(listener: () => void) {
        listeners.add(listener)

        return () => { listeners.delete(listener) }
    }

    function getSnapshot() {
        return value
    }

    function ensureForPage(name: string): Promise<void> {
        if (name.startsWith('Frontend/') || value !== null) {
            return Promise.resolve()
        }

        if (pending === null) {
            pending = Promise.resolve().then(load).then(({ default: provider }) => {
                value = provider
                listeners.forEach(listener => listener())
            }).finally(() => { pending = null })
        }

        return pending
    }

    return { subscribe, getSnapshot, ensureForPage }
}
