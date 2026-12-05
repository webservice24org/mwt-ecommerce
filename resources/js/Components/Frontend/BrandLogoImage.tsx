import { useState } from 'react'
import ResponsiveImage from './Media/ResponsiveImage'
import { catalogImageCandidates } from './Media/catalog-image-candidates'
import type { StorefrontDerivativeCandidate } from './Media/responsive-image'

interface Props {
    url: string
    name: string
    className: string
    candidates?: StorefrontDerivativeCandidate[]
    slot?: 'header' | 'footer'
}

export default function BrandLogoImage({ url, name, className, candidates, slot }: Props) {
    const [failed, setFailed] = useState(false)
    const fallback = <span className="min-w-0 max-w-[96px] truncate font-bold text-white sm:max-w-[160px] lg:max-w-[220px]">{name}</span>
    const verified = slot === undefined ? [] : catalogImageCandidates(candidates, 'branding', slot === 'header' ? 1 : 2, slot === 'header' ? 220 : 640)
    if (verified.length > 0) {
        return <ResponsiveImage src={url} alt={name} candidates={verified}
            sizes={slot === 'header' ? '(min-width: 1024px) 220px, (min-width: 640px) 160px, 96px' : '(min-width: 768px) 25vw, 100vw'}
            priority={slot === 'header'} decoding="async" className={className} pictureClassName="min-w-0 max-w-full" unavailable={fallback} />
    }
    return failed ? fallback : (
        <img src={url} alt={name} className={className} onError={() => setFailed(true)} />
    )
}
