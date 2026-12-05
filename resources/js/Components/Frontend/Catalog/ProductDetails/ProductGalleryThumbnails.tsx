import { memo, useMemo } from 'react'
import ResponsiveImage from '@/Components/Frontend/Media/ResponsiveImage'
import { productImageCandidates } from '@/Components/Frontend/Media/product-image-candidates'
import type { StorefrontMedia } from '@/types/storefront-media'
import { Play } from 'lucide-react'

interface ProductGalleryThumbnailsProps {
    media: StorefrontMedia[]
    selectedKey: string
    productName: string
    onSelect: (key: string) => void
}

function ProductGalleryThumbnails({
    media,
    selectedKey,
    productName,
    onSelect,
}: ProductGalleryThumbnailsProps) {
    const candidatesByIndex = useMemo(() => media.map(item => item.kind === 'image' ? productImageCandidates(item.image, 320) : []), [media])

    return (
        <div
            className="flex w-full min-w-0 max-w-full gap-3 overflow-x-auto overscroll-x-contain pb-2"
            role="group"
            aria-label="Product media thumbnails"
        >
            {media.map((item, index) => {
                const selected = item.key === selectedKey
                const candidates = candidatesByIndex[index]

                return (
                    <button
                        key={item.key}
                        type="button"
                        onClick={() => onSelect(item.key)}
                        aria-pressed={selected}
                        aria-label={
                            item.kind === 'image'
                                ? `View ${productName} image ${index + 1}`
                                : `Play ${productName} video`
                        }
                        className={[
                            'relative size-20 shrink-0 overflow-hidden rounded-xl border bg-neutral-100 transition',
                            'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-offset-2',
                            selected
                                ? 'border-neutral-950 ring-1 ring-neutral-950'
                                : 'border-neutral-200 hover:border-neutral-400',
                        ].join(' ')}
                    >
                        {item.kind === 'image' ? (
                            candidates.length > 0 ? (
                                <ResponsiveImage
                                    src={item.image.url}
                                    alt=""
                                    width={item.image.width}
                                    height={item.image.height}
                                    candidates={candidates}
                                    sizes="80px"
                                    className="h-full w-full object-cover"
                                    pictureClassName="block h-full w-full"
                                    placeholderClassName="h-full w-full bg-neutral-100"
                                />
                            ) : (
                                <img
                                    src={item.image.url}
                                    alt=""
                                    loading="lazy"
                                    decoding="async"
                                    className="h-full w-full object-cover"
                                />
                            )
                        ) : (
                            <span className="flex h-full w-full items-center justify-center">
                                <Play className="size-6" aria-hidden="true" />
                            </span>
                        )}
                    </button>
                )
            })}
        </div>
    )
}

export default memo(ProductGalleryThumbnails)
