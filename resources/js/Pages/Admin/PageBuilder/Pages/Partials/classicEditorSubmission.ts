/** DOM readiness is tied to the installed MicroWeb Tiptap 1.1.0 runtime. */
export function classicEditorBlockReason(form: ParentNode, pending: number, leaving = false): string | null {
    if (pending > 0) return 'Wait for page image uploads to finish.'
    const groups = form.querySelectorAll('.mw-classic-page-editor')
    if (groups.length !== 1) return leaving ? null : 'The Classic Editor is not ready.'
    const group = groups[0]
    if (group.querySelector('.mw-dialog[aria-modal="true"]')) return 'Finish or close the editor dialog first.'
    if (group.querySelector('.mw-tiptap-editor[data-editor-mode="code"]')) return 'Return to Visual mode to apply your HTML changes first.'
    if (leaving) return null
    if (group.querySelector('[data-product-editor-state="loading"], [data-product-editor-state="failed"]')) return 'The Classic Editor must finish loading before saving.'
    const roots = group.querySelectorAll('[data-product-editor-state="mounted"] .mw-tiptap-editor[data-editor-mode="visual"]')
    if (roots.length !== 1 || !roots[0].querySelector('.mw-tiptap-content[contenteditable="true"]')) return 'The Classic Editor is not ready.'
    return null
}

/** Host-managed upload tracks asynchronous image replacement as well as insert dialogs. */
export async function uploadClassicPageImage(file: File, endpoint: string): Promise<{ url: string; path: string; temporary: boolean }> {
    const url = new URL(endpoint, window.location.href)
    if (url.origin !== window.location.origin || url.username || url.password) throw new Error('Invalid page image upload endpoint.')
    const body = new FormData()
    body.append('image', file)
    const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content
    const headers: Record<string, string> = { Accept: 'application/json' }
    if (token) headers['X-CSRF-TOKEN'] = token
    const response = await fetch(url.href, { method: 'POST', body, headers, credentials: 'same-origin', redirect: 'error' })
    const result: unknown = await response.json().catch(() => null)
    if (!response.ok) {
        const message = result && typeof result === 'object' && 'message' in result ? result.message : undefined
        throw new Error(typeof message === 'string' ? message : `Page image upload failed (${response.status}).`)
    }
    if (!result || typeof result !== 'object' || !('url' in result) || !('path' in result) || !('temporary' in result)
        || typeof result.url !== 'string' || typeof result.path !== 'string' || result.temporary !== true
        || !/^(?:[A-Za-z0-9_-][A-Za-z0-9._-]*\/)+owner-[a-f0-9]{64}\/classic-page-[a-f0-9-]{36}\.(jpg|png|webp|gif)$/.test(result.path)
        || result.url !== `/storage/${result.path}`) throw new Error('Invalid page image upload response.')
    return { url: result.url, path: result.path, temporary: true }
}
