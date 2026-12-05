import { useState, type ReactNode } from 'react'
import {
    derivativeSrcSet,
    initialImageStage,
    nextImageStage,
    originalImageDimensions,
    type StorefrontDerivativeCandidate,
} from './responsive-image'

export interface ResponsiveImageProps {
    /** The existing public original URL is always the fallback, never a private file path. */
    src: string | null | undefined
    alt: string
    candidates?: readonly StorefrontDerivativeCandidate[] | null
    width?: number | null
    height?: number | null
    sizes?: string
    sourceMedia?: string
    unavailable?: ReactNode
    priority?: boolean
    loading?: 'lazy' | 'eager'
    draggable?: boolean
    ariaHidden?: boolean
    decoding?: 'async' | 'sync' | 'auto'
    className?: string
    pictureClassName?: string
    placeholderClassName?: string
    unavailableText?: string
}

interface ImageAttemptProps extends ResponsiveImageProps {
    original: string
    srcSet: string
}

function ImageAttempt({
    original,
    srcSet,
    alt,
    width,
    height,
    sizes,
    sourceMedia,
    unavailable,
    priority = false,
    loading,
    draggable,
    ariaHidden,
    decoding,
    className,
    pictureClassName,
    placeholderClassName,
    unavailableText = 'Image unavailable',
}: ImageAttemptProps) {
    const [stage, setStage] = useState(() => initialImageStage(original, srcSet))
    const dimensions = originalImageDimensions(width, height)

    if (stage === 'unavailable') {
        if (unavailable !== undefined) return <>{unavailable}</>

        const decorative = alt.trim() === ''

        return (
            <div
                className={placeholderClassName ?? className}
                role={decorative ? undefined : 'img'}
                aria-label={decorative ? undefined : `${alt} — ${unavailableText}`}
                aria-hidden={decorative ? true : undefined}
                style={
                    dimensions.width !== undefined && dimensions.height !== undefined
                        ? { aspectRatio: `${dimensions.width} / ${dimensions.height}` }
                        : undefined
                }
            >
                {!decorative && <span aria-hidden="true">{unavailableText}</span>}
            </div>
        )
    }

    return (
        <picture className={pictureClassName}>
            {stage === 'enhanced' && (
                <source type="image/webp" media={sourceMedia} srcSet={srcSet} sizes={sizes?.trim() || '100vw'} />
            )}
            <img
                key={stage}
                src={original}
                alt={alt}
                {...dimensions}
                className={className}
                loading={loading ?? (priority ? 'eager' : 'lazy')}
                draggable={draggable}
                aria-hidden={ariaHidden}
                decoding={decoding ?? (priority ? 'sync' : 'async')}
                fetchPriority={priority ? 'high' : 'auto'}
                onError={() => setStage(nextImageStage(stage))}
            />
        </picture>
    )
}

/**
 * Optional responsive enhancement. A failed WebP attempt removes the entire source
 * before retrying the original; an original failure terminates at the placeholder.
 * A changed source/candidate set starts a new attempt, not an effect-driven retry.
 */
export default function ResponsiveImage(props: ResponsiveImageProps) {
    const original = props.src?.trim() ?? ''
    const srcSet = original === '' ? '' : derivativeSrcSet(props.candidates ?? [])

    return (
        <ImageAttempt
            key={JSON.stringify([original, srcSet, props.sourceMedia ?? null])}
            {...props}
            original={original}
            srcSet={srcSet}
        />
    )
}
