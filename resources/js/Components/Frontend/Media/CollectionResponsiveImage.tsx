import ResponsiveImage from './ResponsiveImage'
import { catalogImageCandidates, hasFullResolution } from './catalog-image-candidates'

interface Props {
    module: 'category' | 'brand'
    owner: number
    candidates?: unknown
    src: string
    alt: string
    className: string
    loading?: 'lazy' | 'eager'
    decoding?: 'async' | 'sync' | 'auto'
    draggable?: boolean
}

/** Preserve native preview and original-only markup. Only enhance verified candidate sets. */
export default function CollectionResponsiveImage({ module, owner, candidates: raw, ...image }: Props) {
    const category = module === 'category'
    const candidates = catalogImageCandidates(raw, module, owner, category ? 640 : 320)
    if (candidates.length === 0) return <img {...image} />

    return (
        <ResponsiveImage
            {...image}
            candidates={candidates}
            sizes={category ? '(min-width: 640px) 50vw, 100vw' : '160px'}
            sourceMedia={category && !hasFullResolution(candidates) ? '(max-width: 1280px)' : undefined}
            pictureClassName="contents"
            unavailable={image.alt ? <span className="max-w-full break-words text-sm font-semibold">{image.alt}</span> : <span aria-hidden="true" />}
        />
    )
}
