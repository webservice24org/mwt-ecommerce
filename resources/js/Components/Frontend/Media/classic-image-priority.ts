import { managedEditorPath } from './editor-image-candidates'

/** One initial viewport hint; never change saved HTML, dimensions, sources or later images. */
export function prioritizeClassicImage(container: HTMLElement, html: string, owner: number): () => void {
    const noop = () => {}
    if (html.length > 1048576 || !html.includes('data-mw-path')) return noop

    let restore = noop
    let frame: number | null = null
    let cancelled = false
    let retries = 0

    const choose = () => {
        frame = null
        if (cancelled || !container.isConnected || window.scrollY !== 0 ||
            window.innerWidth <= 0 || window.innerHeight <= 0 ||
            container.querySelector('img[fetchpriority="high"]')) return

        const figures = container.querySelectorAll('figure')
        if (figures.length > 100) return

        let best: { img: HTMLImageElement; priority: string | null; area: number } | null = null
        let pendingGeometry = false
        for (const figure of Array.from(figures)) {
            const path = figure.getAttribute('data-mw-path')
            if (!figure.hasAttribute('data-mw-image') || !path || !managedEditorPath('classic_page', owner, path)) continue
            const images = figure.querySelectorAll('img')
            const img = images[0]
            if (images.length !== 1 || !img || img.parentElement !== figure || img.getAttribute('src') !== `/storage/${path}` ||
                img.getAttribute('loading') !== 'lazy') continue
            const priority = img.getAttribute('fetchpriority')
            if (priority !== null && priority !== 'auto') continue
            const rect = img.getBoundingClientRect()
            const style = window.getComputedStyle(img)
            if (style.visibility !== 'visible' || style.opacity === '0' || style.display === 'none') continue
            if (![rect.left, rect.right, rect.top, rect.bottom].every(Number.isFinite)) continue
            const visibleWidth = Math.min(rect.right, window.innerWidth) - Math.max(rect.left, 0)
            const visibleHeight = Math.min(rect.bottom, window.innerHeight) - Math.max(rect.top, 0)
            if (visibleWidth < 96 || visibleHeight < 64) {
                // A collapsed image near the top may gain layout geometry on the next frame.
                // Do not guess dimensions or promote off-screen/explicitly hidden images.
                if (rect.top >= 0 && rect.top < window.innerHeight && rect.left < window.innerWidth &&
                    rect.right >= 0 && (rect.right === rect.left || rect.bottom === rect.top)) pendingGeometry = true
                continue
            }
            const area = visibleWidth * visibleHeight
            // Stable document-order tie break; never promote more than one image.
            if (best === null || area > best.area) best = { img, priority, area }
        }

        if (best === null) {
            if (pendingGeometry && retries < 2 && typeof window.requestAnimationFrame === 'function') {
                retries++
                frame = window.requestAnimationFrame(choose)
            }
            return
        }

        const { img, priority } = best
        img.setAttribute('fetchpriority', 'high')
        img.setAttribute('loading', 'eager')
        restore = () => {
            if (!container.isConnected || !container.contains(img)) return
            if (img.getAttribute('loading') === 'eager') img.setAttribute('loading', 'lazy')
            if (img.getAttribute('fetchpriority') === 'high') {
                if (priority === null) img.removeAttribute('fetchpriority')
                else img.setAttribute('fetchpriority', priority)
            }
        }
    }

    choose()
    return () => {
        cancelled = true
        if (frame !== null) window.cancelAnimationFrame(frame)
        restore()
    }
}
