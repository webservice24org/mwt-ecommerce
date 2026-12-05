import ResponsiveImage from '@/Components/Frontend/Media/ResponsiveImage'
import { productImageCandidates } from '@/Components/Frontend/Media/product-image-candidates'
import ProductVideoViewer from '@/Components/Frontend/Catalog/ProductDetails/ProductVideoViewer'
import type { StorefrontImage } from '@/types/storefront'
import type { StorefrontMedia } from '@/types/storefront-media'
import { useState } from 'react'

interface ProductGalleryViewerProps {
    media: StorefrontMedia
    productName: string
    imagePosition?: number
}

export default function ProductGalleryViewer({
    media,
    productName,
    imagePosition,
}: ProductGalleryViewerProps) {
    if (media.kind === 'video') {
        return <ProductVideoViewer video={media.video} productName={productName} />
    }

    const customAlt = media.image.alt?.trim()

    const fallbackAlt =
        imagePosition !== undefined ? `${productName} — image ${imagePosition}` : productName

    return (
        <GalleryImage
            key={JSON.stringify([media.image.id, media.image.url])}
            image={media.image}
            alt={customAlt || fallbackAlt}
        />
    )
}

interface GalleryImageProps {
    image: StorefrontImage
    alt: string
}

function GalleryImage({ image, alt }: GalleryImageProps) {
    const [failed, setFailed] = useState(false)

    const candidates = productImageCandidates(image, 1280)

    if (candidates.length > 0) {
        return (
            <div className="aspect-square w-full min-w-0 overflow-hidden rounded-2xl bg-neutral-100">
                <ResponsiveImage
                    src={image.url}
                    alt={alt}
                    width={image.width}
                    height={image.height}
                    candidates={candidates}
                    sizes="(min-width: 1024px) 50vw, 100vw"
                    priority
                    decoding="async"
                    className="h-full w-full object-contain"
                    pictureClassName="block h-full w-full"
                    placeholderClassName="flex h-full w-full min-w-0 items-center justify-center overflow-hidden p-6 text-center text-sm text-neutral-500"
                />
            </div>
        )
    }

    if (failed) {
        return (
            <div
                className="flex aspect-square w-full min-w-0 items-center justify-center overflow-hidden rounded-2xl bg-neutral-100 p-6 text-center text-sm text-neutral-500"
                role="img"
                aria-label={`${alt} — image unavailable`}
            >
                <span className="max-w-full break-words" aria-hidden="true">
                    Image unavailable
                </span>
            </div>
        )
    }

    return (
        <div className="aspect-square w-full min-w-0 overflow-hidden rounded-2xl bg-neutral-100">
            <img
                src={image.url}
                alt={alt}
                width={image.width ?? undefined}
                height={image.height ?? undefined}
                loading="eager"
                decoding="async"
                fetchPriority="high"
                onError={() => setFailed(true)}
                className="h-full w-full object-contain"
            />
        </div>
    )
}
