import { normalizeDerivativeCandidates, type StorefrontDerivativeCandidate } from '../../Media/responsive-image'

export type BuilderSectionImageMap = Readonly<Record<string, readonly StorefrontDerivativeCandidate[]>>
export type BuilderImageMap = Readonly<Partial<Record<number, BuilderSectionImageMap>>>

const edges = { thumbnail: 320, card: 640, detail: 1280, hero: 1920 } as const

/** Exact original URL lookup. Never normalize paths or combine distinct source identities. */
export function builderImageCandidates(
    owner: number,
    sources: BuilderSectionImageMap | undefined,
    original: string,
    target: 160 | 640 | 1280 | 1920,
): StorefrontDerivativeCandidate[] {
    if (!Number.isSafeInteger(owner) || owner < 1 || !sources ||
        !/^\/storage\/page-builder\/pages\/[1-9][0-9]*\/images\/[A-Za-z0-9_.-]+$/.test(original) ||
        !Object.prototype.hasOwnProperty.call(sources, original)) return []

    const route = new RegExp(`/media/derivatives/v1/builder/${owner}/[a-f0-9]{64}/(?:thumbnail|card|detail|hero)/[a-f0-9]{64}\\.webp$`)
    const candidates = normalizeDerivativeCandidates(sources[original])
    if (!candidates.every(candidate => route.test(candidate.url))) return []
    const fullSize = candidates.some(candidate => Math.max(candidate.width, candidate.height) < edges[candidate.profile])
    return fullSize || candidates.some(candidate => candidate.width >= target) ? candidates : []
}

export function builderSourceMedia(candidates: readonly StorefrontDerivativeCandidate[], target: number): string | undefined {
    const fullSize = candidates.some(candidate => Math.max(candidate.width, candidate.height) < edges[candidate.profile])
    // Full-width reduced resources should not be the only option at larger viewport sizes.
    return !fullSize && target === 1920 ? '(max-width: 1920px)' : undefined
}
