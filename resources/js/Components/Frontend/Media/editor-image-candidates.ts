import type { StorefrontDerivativeCandidate } from './responsive-image'

export type EditorImageModule = 'classic_page' | 'product_description'
export type EditorImageMap = Readonly<Record<string, readonly StorefrontDerivativeCandidate[]>>

const uuid = '[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}'
const route = /^\/(?:[A-Za-z0-9_-]+\/)*media\/derivatives\/v1\/editor\/(classic_page|product_description)\/([1-9][0-9]{0,17})\/([a-f0-9]{64})\/(card|detail)\/[a-f0-9]{64}\.webp$/

export function managedEditorPath(module: EditorImageModule, owner: number, path: string): boolean {
    if (!Number.isSafeInteger(owner) || owner < 1 || (module !== 'classic_page' && module !== 'product_description')) return false
    const prefix = module === 'classic_page'
        ? `page-builder/pages/${owner}/classic-media/classic-page-`
        : `editor/images/products/${owner}/description/`
    const match = new RegExp(`^${prefix}${uuid}\\.(?:jpg|jpeg|png|webp)$`).exec(path)
    return match?.[0] === path
}

/** Only one authorized owner/source route, with bounded card/detail dimensions. */
export function editorImageCandidates(value: unknown, module: EditorImageModule, owner: number): StorefrontDerivativeCandidate[] {
    if (!Number.isSafeInteger(owner) || owner < 1 || !Array.isArray(value) || value.length > 2) return []
    let source: string | undefined
    const byWidth = new Map<number, StorefrontDerivativeCandidate>()
    const urls = new Set<string>()
    const profiles = new Set<string>()
    for (const item of value) {
        if (!item || typeof item !== 'object' || Array.isArray(item)) return []
        const { url, width, height, profile } = item as Record<string, unknown>
        if (typeof url !== 'string' || url.length > 512 || (profile !== 'card' && profile !== 'detail') ||
            typeof width !== 'number' || typeof height !== 'number' || !Number.isSafeInteger(width) ||
            !Number.isSafeInteger(height) || width < 1 || height < 1) return []
        const match = route.exec(url)
        if (!match || match[0] !== url || match[1] !== module || match[2] !== String(owner) || match[4] !== profile ||
            Math.max(width, height) > (profile === 'card' ? 640 : 1280)) return []
        const identity = url.slice(0, url.lastIndexOf(`/${profile}/`))
        if (source !== undefined && source !== identity) return []
        if (urls.has(url) || profiles.has(profile)) return []
        source = identity
        urls.add(url)
        profiles.add(profile)
        if (!byWidth.has(width)) byWidth.set(width, { url, width, height, profile })
    }
    const candidates = [...byWidth.values()].sort((a, b) => a.width - b.width)
    // A strictly below-profile-edge result is full-size (the encoder never upscales).
    // Otherwise require a 1280w candidate for potentially full-width rich text.
    return candidates.some(c => Math.max(c.width, c.height) < (c.profile === 'card' ? 640 : 1280) || c.width >= 1280)
        ? candidates : []
}

/** Apply only to the existing sanitized DOM; never parse or serialize HTML again. */
export function installEditorImageCandidates(container: HTMLElement, html: string, module: EditorImageModule, owner: number, map?: EditorImageMap): () => void {
    const noop = () => {}
    if (!map || Object.keys(map).length === 0 || Object.keys(map).length > 12 ||
        !html.includes('data-mw-path') || html.length > 1048576) return noop
    const figures = container.querySelectorAll('figure')
    if (figures.length > 100) return noop
    const enhanced = new Map<HTMLImageElement, { srcset: string; sizes: string }>()
    const restore = (img: HTMLImageElement) => {
        const attributes = enhanced.get(img)
        if (!attributes) return
        enhanced.delete(img)
        if (img.getAttribute('srcset') === attributes.srcset) img.removeAttribute('srcset')
        if (img.getAttribute('sizes') === attributes.sizes) img.removeAttribute('sizes')
    }
    const onError = (event: Event) => {
        if (event.target instanceof HTMLImageElement) restore(event.target)
    }
    // Native capture works for errors on images created by dangerouslySetInnerHTML.
    // Attach before assigning srcset. A failed original is left to native image/alt handling.
    container.addEventListener('error', onError, true)
    for (const figure of Array.from(figures)) {
        const path = figure.getAttribute('data-mw-path')
        if (!figure.hasAttribute('data-mw-image') || !path || !managedEditorPath(module, owner, path)) continue
        const original = `/storage/${path}`
        const images = figure.querySelectorAll('img')
        const img = images[0]
        if (images.length !== 1 || !img || img.parentElement !== figure || img.getAttribute('src') !== original ||
            img.hasAttribute('srcset') || img.hasAttribute('sizes') ||
            !Object.prototype.hasOwnProperty.call(map, original)) continue
        const candidates = editorImageCandidates(map[original], module, owner)
        if (!candidates.length) continue
        // Avoid inflating the intrinsic width of smaller full-resolution images.
        const maxWidth = candidates[candidates.length - 1].width
        const sizes = `(max-width: ${maxWidth}px) 100vw, ${maxWidth}px`
        const srcset = candidates.map(candidate => `${candidate.url} ${candidate.width}w`).join(', ')
        enhanced.set(img, { srcset, sizes })
        img.setAttribute('sizes', sizes)
        img.setAttribute('srcset', srcset)
    }
    return () => {
        container.removeEventListener('error', onError, true)
        for (const img of enhanced.keys()) {
            if (container.isConnected && container.contains(img)) restore(img)
        }
        enhanced.clear()
    }
}
