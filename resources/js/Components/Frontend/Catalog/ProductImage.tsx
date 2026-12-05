import ResponsiveImage from '@/Components/Frontend/Media/ResponsiveImage'
import { productImageCandidates } from '@/Components/Frontend/Media/product-image-candidates'
import type { StorefrontImage } from '@/types/storefront'
import { memo, useMemo, useState } from 'react'

interface ProductImageProps {
    image: StorefrontImage | null
    alt: string
    className?: string
    sizes?: string
    priority?: boolean
    /** Listing hint: do not change the image quality target or decoding mode. */
    listingPriority?: boolean
}

function ProductImage({
    image,
    alt,
    className = '',
    sizes = '(min-width: 1280px) 25vw, (min-width: 1024px) 33vw, (min-width: 640px) 50vw, 100vw',
    priority: detailPriority = false,
    listingPriority = false,
}: ProductImageProps) {
    const [failedUrl, setFailedUrl] = useState<string | null>(null)

    const priority = detailPriority || listingPriority
    const candidates = useMemo(() => productImageCandidates(image, detailPriority ? 1280 : 640), [image, detailPriority])

    if (image && candidates.length > 0) {
        return (
            <ResponsiveImage
                src={image.url}
                alt={image.alt?.trim() || alt}
                width={image.width}
                height={image.height}
                candidates={candidates}
                sizes={sizes}
                priority={priority}
                decoding={detailPriority ? 'sync' : 'async'}
                className={`aspect-square object-cover ${className}`}
                pictureClassName="block h-full w-full"
                placeholderClassName={`flex !aspect-square min-w-0 items-center justify-center overflow-hidden bg-neutral-100 px-4 text-center text-xs text-neutral-400 ${className}`}
            />
        )
    }

    const hasValidImage = image !== null && image.url.trim() !== '' && failedUrl !== image.url

    if (!hasValidImage) {
        return (
            <div
                className={`flex aspect-square min-w-0 items-center justify-center overflow-hidden bg-neutral-100 ${className}`}
                role="img"
                aria-label={`${alt} — image unavailable`}
            >
                <span
                    className="max-w-full break-words px-4 text-center text-xs text-neutral-400"
                    aria-hidden="true"
                >
                    Image unavailable
                </span>
            </div>
        )
    }

    return (
        <img
            src={image.url}
            alt={image.alt?.trim() || alt}
            width={image.width ?? undefined}
            height={image.height ?? undefined}
            sizes={sizes}
            loading={priority ? 'eager' : 'lazy'}
            decoding={detailPriority ? 'sync' : 'async'}
            fetchPriority={priority ? 'high' : 'auto'}
            className={`aspect-square object-cover ${className}`}
            onError={() => setFailedUrl(image.url)}
        />
    )
}

export default memo(ProductImage)
