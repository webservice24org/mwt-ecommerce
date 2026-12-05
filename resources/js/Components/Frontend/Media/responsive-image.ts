export type StorefrontDerivativeProfile = 'thumbnail' | 'card' | 'detail' | 'hero'

/** Matches the public D4A.7A resolver payload; no private paths are accepted. */
export interface StorefrontDerivativeCandidate {
    url: string
    width: number
    height: number
    profile: StorefrontDerivativeProfile
}

const maxEdges = { thumbnail: 320, card: 640, detail: 1280, hero: 1920 } as const

// Optional simple application mount path, then the exact authorized delivery route.
// No protocol-relative URLs, query strings, fragments, encoded segments or srcset separators.
const deliveryRoute =
    /^\/(?:[A-Za-z0-9_-]+\/)*media\/derivatives\/v1\/(product|category|brand|branding|builder)\/([1-9][0-9]{0,17})\/([a-f0-9]{64}\/)?(thumbnail|card|detail|hero)\/[a-f0-9]{64}\.webp$/

function positiveInteger(value: unknown): value is number {
    return typeof value === 'number' && Number.isSafeInteger(value) && value > 0
}

/** Invalid enhancement data never replaces the caller's original image. */
export function normalizeDerivativeCandidates(value: unknown): StorefrontDerivativeCandidate[] {
    if (!Array.isArray(value) || value.length > 16) {
        return []
    }

    const byWidth = new Map<number, StorefrontDerivativeCandidate>()
    const byUrl = new Set<string>()
    let ownerRoute: string | undefined

    for (const candidate of value) {
        if (candidate === null || typeof candidate !== 'object' || Array.isArray(candidate)) {
            continue
        }

        const { url, width, height, profile } = candidate as Record<string, unknown>
        if (
            typeof url !== 'string' ||
            url.length > 512 ||
            !positiveInteger(width) ||
            !positiveInteger(height)
        ) {
            continue
        }

        const match = deliveryRoute.exec(url)
        if (
            !match ||
            match[0] !== url ||
            (profile !== 'thumbnail' && profile !== 'card' && profile !== 'detail' && profile !== 'hero')
        ) {
            continue
        }

        if (match[4] !== profile || (match[1] === 'builder') !== Boolean(match[3]) ||
            (profile === 'detail' && match[1] !== 'product' && match[1] !== 'builder') ||
            (profile === 'hero' && match[1] !== 'builder')) {
            continue
        }

        if (match[1] === 'branding' && match[2] !== '1' && match[2] !== '2') {
            continue
        }

        if (Math.max(width, height) > maxEdges[profile]) {
            continue
        }

        const route = url.slice(0, url.lastIndexOf(`/${profile}/`))
        if (ownerRoute !== undefined && ownerRoute !== route) {
            // Never compose a srcset from multiple saved owners or application mounts.
            return []
        }
        ownerRoute = route

        if (!byWidth.has(width) && !byUrl.has(url)) {
            byWidth.set(width, { url, width, height, profile })
            byUrl.add(url)
        }
    }

    return [...byWidth.values()].sort((first, second) => first.width - second.width)
}

export function derivativeSrcSet(candidates: readonly StorefrontDerivativeCandidate[]): string {
    return normalizeDerivativeCandidates(candidates)
        .map(({ url, width }) => `${url} ${width}w`)
        .join(', ')
}

export function originalImageDimensions(
    width: unknown,
    height: unknown,
): { width?: number; height?: number } {
    return positiveInteger(width) && positiveInteger(height) ? { width, height } : {}
}

export type ResponsiveImageStage = 'enhanced' | 'original' | 'unavailable'

export function initialImageStage(original: string, srcSet: string): ResponsiveImageStage {
    return original === '' ? 'unavailable' : srcSet === '' ? 'original' : 'enhanced'
}

export function nextImageStage(stage: ResponsiveImageStage): ResponsiveImageStage {
    return stage === 'enhanced' ? 'original' : 'unavailable'
}
