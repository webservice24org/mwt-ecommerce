import { normalizeDerivativeCandidates, type StorefrontDerivativeCandidate } from './responsive-image'

/** A strictly smaller max-edge than the profile target proves no downscale for a verified v1 candidate. */
export function hasFullResolution(candidates: readonly StorefrontDerivativeCandidate[]): boolean {
    return candidates.some(candidate => Math.max(candidate.width, candidate.height) < (candidate.profile === 'thumbnail' ? 320 : 640))
}

/** Never use another owner's candidates or a thumbnail as the only wide image. */
export function catalogImageCandidates(
    candidates: unknown,
    module: 'category' | 'brand' | 'branding',
    owner: number,
    minimumWidth: number,
): StorefrontDerivativeCandidate[] {
    if (!Number.isSafeInteger(owner) || owner < 1) return []
    const route = new RegExp(`/media/derivatives/v1/${module}/${owner}/(?:thumbnail|card)/[a-f0-9]{64}\\.webp$`)
    const valid = normalizeDerivativeCandidates(candidates).filter(candidate => route.test(candidate.url))
    return (hasFullResolution(valid) || valid.some(candidate => candidate.width >= minimumWidth)) ? valid : []
}
