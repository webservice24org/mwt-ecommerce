import type { StorefrontImage } from '@/types/storefront'
import { normalizeDerivativeCandidates, type StorefrontDerivativeCandidate } from './responsive-image'

/** Do not use a small-only source set for a larger presentation of a large original. */
export function productImageCandidates(
    image: StorefrontImage | null,
    target: 320 | 640 | 1280,
): StorefrontDerivativeCandidate[] {
    if (!image || !Number.isSafeInteger(image.id) || image.id < 1 || !image.url.trim()) return []

    const ownerRoute = new RegExp(`/media/derivatives/v1/product/${image.id}/(?:thumbnail|card|detail)/[a-f0-9]{64}\\.webp$`)
    const candidates = normalizeDerivativeCandidates(image.candidates).filter(candidate => ownerRoute.test(candidate.url))
    const known = typeof image.width === 'number' && Number.isSafeInteger(image.width) && image.width > 0
        && typeof image.height === 'number' && Number.isSafeInteger(image.height) && image.height > 0
    const required = known ? Math.min(target, Math.max(image.width!, image.height!)) : target
    const adequate = candidates.some(candidate => Math.max(candidate.width, candidate.height) >= required
        || (!known && (candidate.profile === 'detail' || (target <= 640 && candidate.profile === 'card') || target === 320)))

    return adequate ? candidates : []
}
