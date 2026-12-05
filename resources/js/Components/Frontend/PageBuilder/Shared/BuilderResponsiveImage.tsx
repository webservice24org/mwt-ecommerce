import { createContext, useContext } from 'react'
import ResponsiveImage from '../../Media/ResponsiveImage'
import { builderImageCandidates, builderSourceMedia, type BuilderSectionImageMap } from './builder-image-candidates'

export const BuilderImageContext = createContext<{ owner: number; sources?: BuilderSectionImageMap; criticalHero?: boolean } | null>(null)

interface Props {
    src: string
    alt: string
    className: string
    target: 160 | 640 | 1280 | 1920
    sizes: string
    priority?: boolean
    loading?: 'lazy' | 'eager'
    decoding?: 'async' | 'sync' | 'auto'
    draggable?: boolean
    'aria-hidden'?: boolean | 'true' | 'false'
}

/** Admin previews and feature-off responses use the existing img element exactly. */
export default function BuilderResponsiveImage({ target, sizes, priority = false, ...image }: Props) {
    const context = useContext(BuilderImageContext)
    const candidates = context ? builderImageCandidates(context.owner, context.sources, image.src, target) : []
    if (!candidates.length) return <img {...image} {...(priority ? { fetchPriority: 'high' as const } : {})} />

    return (
        <ResponsiveImage
            src={image.src}
            alt={image.alt}
            className={image.className}
            placeholderClassName={image.className}
            pictureClassName="contents"
            candidates={candidates}
            sizes={sizes}
            sourceMedia={builderSourceMedia(candidates, target)}
            priority={priority || undefined}
            loading={image.loading ?? 'eager'}
            decoding={image.decoding ?? 'auto'}
            draggable={image.draggable}
            ariaHidden={image['aria-hidden'] === undefined ? undefined : image['aria-hidden'] === true || image['aria-hidden'] === 'true'}
        />
    )
}
