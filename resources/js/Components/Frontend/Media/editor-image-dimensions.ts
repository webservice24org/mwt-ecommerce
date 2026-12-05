import { managedEditorPath } from './editor-image-candidates'

export interface ImageDimensions {
    width: number
    height: number
}

export type EditorImageDimensionsMap = Readonly<Record<string, ImageDimensions>>

export function layoutDimensions(value: unknown): ImageDimensions | undefined {
    if (!value || typeof value !== 'object' || Array.isArray(value)) return undefined
    const { width, height } = value as Record<string, unknown>
    if (typeof width !== 'number' || typeof height !== 'number' || !Number.isSafeInteger(width) ||
        !Number.isSafeInteger(height) || width < 1 || height < 1 || Math.max(width, height) > 6000 ||
        width * height > 12000000) return undefined
    return { width, height }
}

/** Reserve intrinsic geometry before candidate selection or priority promotion. */
export function installEditorImageDimensions(container: HTMLElement, html: string, owner: number, map?: EditorImageDimensionsMap): () => void {
    const noop = () => {}
    if (!map || Object.keys(map).length > 12 || !html.includes('data-mw-path') || html.length > 1048576) return noop
    const figures = container.querySelectorAll('figure')
    if (figures.length > 100) return noop
    const installed = new Map<HTMLImageElement, { width: string; height: string }>()
    for (const figure of Array.from(figures)) {
        const path = figure.getAttribute('data-mw-path')
        if (!figure.hasAttribute('data-mw-image') || !path || !managedEditorPath('classic_page', owner, path)) continue
        const original = `/storage/${path}`
        const images = figure.querySelectorAll('img')
        const img = images[0]
        if (images.length !== 1 || !img || img.parentElement !== figure || img.getAttribute('src') !== original ||
            img.hasAttribute('width') || img.hasAttribute('height') || img.hasAttribute('srcset') ||
            img.hasAttribute('sizes') || !Object.prototype.hasOwnProperty.call(map, original)) continue
        const dimensions = layoutDimensions(map[original])
        if (!dimensions) continue
        const attributes = { width: String(dimensions.width), height: String(dimensions.height) }
        installed.set(img, attributes)
        img.setAttribute('width', attributes.width)
        img.setAttribute('height', attributes.height)
    }
    return () => {
        for (const [img, attributes] of installed) {
            if (!container.contains(img)) continue
            if (img.getAttribute('width') === attributes.width) img.removeAttribute('width')
            if (img.getAttribute('height') === attributes.height) img.removeAttribute('height')
        }
        installed.clear()
    }
}
