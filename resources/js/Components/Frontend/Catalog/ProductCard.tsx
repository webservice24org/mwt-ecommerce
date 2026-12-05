import { memo } from 'react'
import { useProductCardTheme } from '@/lib/useProductCardTheme'
import ProductCardPurchaseActions from '@/Components/Frontend/Catalog/ProductCardPurchaseActions'
import ProductImage from '@/Components/Frontend/Catalog/ProductImage'
import ProductPrice from '@/Components/Frontend/Catalog/ProductPrice'
import WishlistToggleButton from '@/Components/Frontend/Wishlist/WishlistToggleButton'
import type { StorefrontProductCard as ProductCardData } from '@/types/storefront'
import { Link } from '@inertiajs/react'

interface ProductCardProps {
    product: ProductCardData
    showPrice?: boolean
    showBadges?: boolean
    prioritizeImage?: boolean
    deferMedia?: boolean
}

function ProductCard({
    product,
    showPrice = true,
    showBadges = true,
    prioritizeImage = false,
    deferMedia = false,
}: ProductCardProps) {
    const theme = useProductCardTheme()
    const productUrl = `/products/${product.slug}`

    return (
        <article style={theme.style} className={`${theme.className} group flex h-full min-w-0 flex-col overflow-hidden rounded-xl border border-neutral-200 bg-white transition-shadow duration-200 hover:shadow-sm focus-within:ring-2 focus-within:ring-neutral-950 focus-within:ring-offset-2`}>
            <div className="relative min-w-0">
                <Link
                    href={productUrl}
                    className="relative block min-w-0 overflow-hidden focus-visible:outline-none"
                    aria-label={`View ${product.name}${showBadges && product.is_featured ? ' — Featured' : ''}`}
                >
                    <div className={`aspect-square overflow-hidden bg-neutral-100${deferMedia && !prioritizeImage ? ' mwt-deferred-card-media' : ''}`}>
                        <ProductImage
                            image={product.image}
                            listingPriority={prioritizeImage}
                            alt={product.name}
                            className="h-full w-full transition duration-300 group-hover:scale-[1.02]"
                            sizes="(min-width: 1280px) 25vw, (min-width: 1024px) 33vw, (min-width: 640px) 50vw, 100vw"
                        />
                    </div>

                    {showBadges && product.is_featured && (
                        <span className="absolute left-3 top-3 max-w-[calc(100%-1.5rem)] truncate rounded-full bg-neutral-950 px-2.5 py-1 text-xs font-medium text-white">
                            Featured
                        </span>
                    )}
                </Link>

                <WishlistToggleButton
                    productId={product.id}
                    className="absolute right-3 top-3 z-10 shadow-sm"
                />
            </div>

            <div className="flex min-w-0 flex-1 flex-col p-4">
                {product.brand && (
                    <p
                        className="mwt-card-copy min-w-0 truncate text-xs font-medium uppercase tracking-wide text-neutral-500"
                        title={product.brand.name}
                    >
                        {product.brand.name}
                    </p>
                )}

                <h2 className="mt-1 min-w-0 text-base font-medium leading-6 text-neutral-950">
                    <Link
                        href={productUrl}
                        className="mwt-card-title line-clamp-2 block min-w-0 break-words rounded-sm underline-offset-4 transition hover:text-neutral-600 hover:underline focus-visible:outline-none"
                    >
                        {product.name}
                    </Link>
                </h2>

                {product.short_description && (
                    <p className="mwt-card-copy mt-2 min-w-0 line-clamp-2 break-words text-sm leading-5 text-neutral-600">
                        {product.short_description}
                    </p>
                )}

                {showPrice && (
                    <ProductPrice
                        mode="listing"
                        pricing={product.pricing}
                        className="mt-auto min-w-0 pt-4"
                    />
                )}

                <ProductCardPurchaseActions product={product} />
            </div>
        </article>
    )
}

export default memo(ProductCard)
