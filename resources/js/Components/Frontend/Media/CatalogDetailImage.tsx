import { layoutDimensions, type ImageDimensions } from './editor-image-dimensions'
import ResponsiveImage from './ResponsiveImage'
import { catalogImageCandidates, hasFullResolution } from './catalog-image-candidates'
import type { StorefrontDerivativeCandidate } from './responsive-image'

interface Props {
    module: 'category' | 'brand'
    owner: number
    src: string
    alt: string
    className: string
    candidates?: StorefrontDerivativeCandidate[]
    dimensions?: ImageDimensions | null
}

export default function CatalogDetailImage({ module, owner, src, alt, className, candidates, dimensions }: Props) {
    // These full-width containers may exceed the existing 640px profile on desktop.
    // Use reduced-resolution derivatives only on narrow screens. Full-size WebP
    // conversions preserve the original pixel dimensions at all viewport sizes.
    const geometry = layoutDimensions(dimensions)
    const verified = catalogImageCandidates(candidates, module, owner, 640)
    if (verified.length === 0) {
        return <img src={src} alt={alt} {...geometry} loading="eager" fetchPriority={module === 'brand' ? 'high' : 'auto'} decoding="async" className={className} />
    }
    return (
        <ResponsiveImage src={src} alt={alt} {...geometry} candidates={verified} sizes="100vw"
            sourceMedia={hasFullResolution(verified) ? undefined : '(max-width: 640px)'}
            priority decoding="async" className={className} pictureClassName={module === 'category' ? 'block' : 'min-w-0 max-w-full'} />
    )
}
