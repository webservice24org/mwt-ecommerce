/** Share one in-flight or successful import across editor instances. */
export function createSharedProductEditorLoader<T>(load: () => Promise<T>): () => Promise<T> {
    let current: Promise<T> | undefined

    return () => {
        if (!current) {
            current = Promise.resolve().then(load).catch((error: unknown) => {
                current = undefined
                throw error
            })
        }

        return current
    }
}
