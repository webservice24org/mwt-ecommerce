/** Cached, single-flight family module. A failed optional module does not prevent page mounting. */
export function createSectionFamilyResource<T>(load: () => Promise<T>) {
    let result: { value: T } | { failed: true } | undefined
    let pending: Promise<void> | undefined

    function prepare(): Promise<void> {
        if (result) return Promise.resolve()
        if (!pending) {
            pending = Promise.resolve().then(load).then(
                value => { result = { value } },
                () => { result = { failed: true } },
            )
        }
        return pending
    }

    function read(): { value: T } | { failed: true } {
        if (result) return result
        throw prepare()
    }

    return { prepare, read }
}
