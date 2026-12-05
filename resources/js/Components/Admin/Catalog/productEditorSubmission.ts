/** Runtime DOM contract of MicroWeb Tiptap 1.1.0. The wrapper alone is not readiness. */
export function areProductEditorsReady(form: ParentNode): boolean {
    const groups = form.querySelectorAll('.mw-product-editor')
    if (groups.length !== 2) return false

    return Array.from(groups).every((group) => {
        const mounted = group.querySelectorAll('[data-product-editor-state="mounted"]')
        if (mounted.length !== 1 || group.querySelector('[data-product-editor-state="failed"], [data-product-editor-state="loading"]')) return false

        const roots = mounted[0].querySelectorAll('.mw-tiptap-editor')
        if (roots.length !== 1) return false
        const editor = roots[0]
        const mode = editor.getAttribute('data-editor-mode')
        // Code mode remains a separate submit guard in ProductForm.
        if (mode === 'code') return true
        return mode === 'visual' && !!editor.querySelector('.mw-tiptap-content[contenteditable="true"]')
    })
}
