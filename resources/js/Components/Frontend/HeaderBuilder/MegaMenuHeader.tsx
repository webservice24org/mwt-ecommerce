import { accountInitials, resolveGuestAccountUrl } from './headerAccountHelpers'
import { createSectionFamilyResource } from '@/Components/Frontend/PageBuilder/sectionFamilyResource'
import AppearanceSwitcher from '@/Components/Appearance/AppearanceSwitcher'
import type { StorefrontDerivativeCandidate } from '@/Components/Frontend/Media/responsive-image'
import BrandLogoImage from '@/Components/Frontend/BrandLogoImage'
import { builderStyleProps } from '@/lib/builderStyle'
import { Link, router, usePage } from '@inertiajs/react'
import { ChevronDown, Heart, Menu, Search, ShoppingBag, UserRound, X } from 'lucide-react'
import { type FormEvent, type RefObject, Suspense, useEffect, useId, useRef, useState } from 'react'

import type { PageProps } from '@/types'
import type { HeaderConfig } from '@/types/header-builder'
import {
    STOREFRONT_CART_CHANGED,
    type StorefrontCartChangedDetail,
} from '@/lib/storefrontCart'
import {
    STOREFRONT_WISHLIST_CHANGED,
    type StorefrontWishlistChangedDetail,
} from '@/lib/storefrontWishlist'
import type {
    StorefrontAuth,
    StorefrontAuthUser,
    StorefrontCart,
    StorefrontCategoryMenu,
    StorefrontSearchSuggestion,
    StorefrontWishlist,
} from '@/types/storefront'

interface Props {
    config: HeaderConfig
    logoCandidates?: StorefrontDerivativeCandidate[]
    wishlist?: StorefrontWishlist
    cart?: StorefrontCart
}

type HeaderPageProps = PageProps<{
    auth?: StorefrontAuth
    storefrontCategoryMenu?: StorefrontCategoryMenu
}>

export default function MegaMenuHeader({ config, wishlist, cart, logoCandidates }: Props) {
    const { auth, storefrontCategoryMenu } = usePage<HeaderPageProps>().props

    const categoryMenu = storefrontCategoryMenu ?? []
    const user = auth?.user ?? null

    const [searchQuery, setSearchQuery] = useState('')
    const [searchOpen, setSearchOpen] = useState(false)
    const [megaMenuOpen, setMegaMenuOpen] = useState(false)
    const [accountOpen, setAccountOpen] = useState(false)
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false)
    const [wishlistCountOverride, setWishlistCountOverride] = useState<number | null>(null)
    const wishlistCount = wishlistCountOverride ?? wishlist?.count ?? 0
    const [cartState, setCartState] = useState<StorefrontCart>(
        cart ?? {
            items: [],
            item_count: 0,
            subtotal: 0,
            promo: null,
            discount_total: 0,
            grand_total: 0,
        },
    )
    const [cartOpen, setCartOpen] = useState(false)

    const searchPopupId = useId()
    const megaMenuId = useId()
    const accountMenuId = useId()
    const mobileMenuId = useId()
    const cartDrawerId = useId()

    const cartTriggerRef = useRef<HTMLButtonElement>(null)
    const accountTriggerRef = useRef<HTMLButtonElement>(null)

    useEffect(() => {
        const handleWishlistChanged = (event: Event) => {
            const customEvent = event as CustomEvent<StorefrontWishlistChangedDetail>

            setWishlistCountOverride(customEvent.detail.count)
        }

        window.addEventListener(STOREFRONT_WISHLIST_CHANGED, handleWishlistChanged)

        const removeFinishListener = router.on('finish', () => {
            setWishlistCountOverride(null)
        })

        return () => {
            window.removeEventListener(STOREFRONT_WISHLIST_CHANGED, handleWishlistChanged)
            removeFinishListener()
        }
    }, [])

    useEffect(() => {
        const handleCartChanged = (event: Event) => {
            const customEvent = event as CustomEvent<StorefrontCartChangedDetail>

            setCartState(customEvent.detail.cart)

            if (customEvent.detail.openDrawer) {
                setSearchOpen(false)
                setMegaMenuOpen(false)
                setAccountOpen(false)
                setMobileMenuOpen(false)
                setCartOpen(true)
            }
        }

        window.addEventListener(STOREFRONT_CART_CHANGED, handleCartChanged)

        return () => {
            window.removeEventListener(STOREFRONT_CART_CHANGED, handleCartChanged)
        }
    }, [])

    useEffect(() => {
        const handleKeyDown = (event: KeyboardEvent) => {
            if (event.key !== 'Escape') {
                return
            }

            setSearchOpen(false)
            setMegaMenuOpen(false)
            setMobileMenuOpen(false)

            if (accountOpen) {
                setAccountOpen(false)

                window.setTimeout(() => {
                    accountTriggerRef.current?.focus()
                }, 0)
            }

            if (cartOpen) {
                setCartOpen(false)

                window.setTimeout(() => {
                    cartTriggerRef.current?.focus()
                }, 0)
            }
        }

        window.addEventListener('keydown', handleKeyDown)

        return () => {
            window.removeEventListener('keydown', handleKeyDown)
        }
    }, [accountOpen, cartOpen])

    useEffect(() => {
        if (!cartOpen) {
            return
        }

        const previousOverflow = document.body.style.overflow

        document.body.style.overflow = 'hidden'

        return () => {
            document.body.style.overflow = previousOverflow
        }
    }, [cartOpen])

    const closeTransientMenus = () => {
        setSearchOpen(false)
        setMegaMenuOpen(false)
        setAccountOpen(false)
        setMobileMenuOpen(false)
    }

    const closeCart = () => {
        setCartOpen(false)

        window.setTimeout(() => {
            cartTriggerRef.current?.focus()
        }, 0)
    }

    const handleSearchToggle = () => {
        const next = !searchOpen

        closeTransientMenus()
        setSearchOpen(next)
    }

    const handleMegaMenuToggle = () => {
        const next = !megaMenuOpen

        closeTransientMenus()
        setMegaMenuOpen(next)
    }

    const closeAccount = (restoreFocus = true) => {
        setAccountOpen(false)

        if (restoreFocus) {
            window.setTimeout(() => {
                accountTriggerRef.current?.focus()
            }, 0)
        }
    }

    const handleAccountToggle = () => {
        if (accountOpen) {
            closeAccount()

            return
        }

        closeTransientMenus()
        setAccountOpen(true)
    }

    const handleMobileMenuToggle = () => {
        const next = !mobileMenuOpen

        closeTransientMenus()
        setMobileMenuOpen(next)
    }

    const handleCartToggle = () => {
        const next = !cartOpen

        closeTransientMenus()
        setCartOpen(next)
    }

    return (
        <header className="mwt-adaptive-chrome relative z-40 w-full min-w-0 bg-neutral-950 text-white">
            <AnnouncementBar config={config} />

            <MainHeader
                config={config}
                logoCandidates={logoCandidates}
                user={user}
                wishlistCount={wishlistCount}
                cartCount={cartState.item_count}
                cartOpen={cartOpen}
                searchQuery={searchQuery}
                searchOpen={searchOpen}
                accountOpen={accountOpen}
                mobileMenuOpen={mobileMenuOpen}
                searchPopupId={searchPopupId}
                accountMenuId={accountMenuId}
                mobileMenuId={mobileMenuId}
                cartDrawerId={cartDrawerId}
                cartTriggerRef={cartTriggerRef}
                accountTriggerRef={accountTriggerRef}
                onSearchQueryChange={setSearchQuery}
                onSearchToggle={handleSearchToggle}
                onAccountToggle={handleAccountToggle}
                onAccountClose={closeAccount}
                onMobileMenuToggle={handleMobileMenuToggle}
                onCartToggle={handleCartToggle}
            />

            <DesktopNavigation
                config={config}
                megaMenuId={megaMenuId}
                megaMenuOpen={megaMenuOpen}
                onMegaMenuToggle={handleMegaMenuToggle}
            />

            {megaMenuOpen && (
                <Suspense fallback={<NavigationPending id={megaMenuId} mobile={false} />}>
                    <DeferredMegaMenu id={megaMenuId} config={config} categories={categoryMenu} />
                </Suspense>
            )}

            {mobileMenuOpen && (
                <Suspense fallback={<NavigationPending id={mobileMenuId} mobile />}>
                <DeferredMobileMenu
                    id={mobileMenuId}
                    config={config}
                    user={user}
                    wishlistCount={wishlistCount}
                    categories={categoryMenu}
                    searchQuery={searchQuery}
                    onSearchQueryChange={setSearchQuery}
                    onClose={() => setMobileMenuOpen(false)}
                />
                </Suspense>
            )}

            {cartOpen && <CartDrawer id={cartDrawerId} cart={cartState} onClose={closeCart} />}
        </header>
    )
}

function AnnouncementBar({ config }: { config: HeaderConfig }) {
    if (!config.announcement.enabled) {
        return null
    }

    return (
        <div {...builderStyleProps(config.style, 'announcement')} className="min-w-0 border-b border-indigo-500/30 bg-gradient-to-r from-indigo-700 via-violet-700 to-indigo-800 text-white">
            <div className="mx-auto flex min-h-9 w-full max-w-7xl min-w-0 items-center justify-between gap-3 px-2 py-2 sm:gap-6 sm:px-6 lg:px-8">
                <div className="flex min-w-0 flex-1 items-center gap-2">
                    {config.announcement.badge && (
                        <span className="shrink-0 rounded-full bg-white/20 px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wide">
                            {config.announcement.badge}
                        </span>
                    )}

                    <p
                        title={config.announcement.message}
                        className="min-w-0 flex-1 truncate text-[11px] font-medium"
                    >
                        {config.announcement.message}

                        {config.announcement.promo_code && (
                            <>
                                {' Use code '}
                                <strong className="font-extrabold underline">
                                    {config.announcement.promo_code}
                                </strong>
                            </>
                        )}

                        {config.announcement.promo_suffix && (
                            <> {config.announcement.promo_suffix}</>
                        )}
                    </p>
                </div>

                <div className="hidden shrink-0 items-center gap-4 text-[10px] text-indigo-100 md:flex lg:gap-6">
                    {config.announcement.links
                        .filter((link) => link.label.trim() !== '')
                        .map((link, index) => (
                            <Link
                                key={`${link.label}-${index}`}
                                href={link.url || '#'}
                                title={link.label}
                                className="max-w-40 truncate whitespace-nowrap transition hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/80"
                            >
                                {link.label}
                            </Link>
                        ))}

                    {config.announcement.currency_label && (
                        <span className="inline-flex max-w-28 items-center gap-1 whitespace-nowrap">
                            <span className="truncate">{config.announcement.currency_label}</span>
                            <ChevronDown className="h-3 w-3 shrink-0" aria-hidden="true" />
                        </span>
                    )}
                </div>
            </div>
        </div>
    )
}

function MainHeader({
    config,
    logoCandidates,
    user,
    wishlistCount,
    cartCount,
    cartOpen,
    searchQuery,
    searchOpen,
    accountOpen,
    mobileMenuOpen,
    searchPopupId,
    accountMenuId,
    mobileMenuId,
    cartDrawerId,
    cartTriggerRef,
    accountTriggerRef,
    onSearchQueryChange,
    onSearchToggle,
    onAccountToggle,
    onAccountClose,
    onMobileMenuToggle,
    onCartToggle,
}: {
    config: HeaderConfig
    logoCandidates?: StorefrontDerivativeCandidate[]
    user: StorefrontAuthUser | null
    wishlistCount: number
    cartCount: number
    cartOpen: boolean
    searchQuery: string
    searchOpen: boolean
    accountOpen: boolean
    mobileMenuOpen: boolean
    searchPopupId: string
    accountMenuId: string
    mobileMenuId: string
    cartDrawerId: string
    cartTriggerRef: RefObject<HTMLButtonElement>
    accountTriggerRef: RefObject<HTMLButtonElement>
    onSearchQueryChange: (value: string) => void
    onSearchToggle: () => void
    onAccountToggle: () => void
    onAccountClose: (restoreFocus?: boolean) => void
    onMobileMenuToggle: () => void
    onCartToggle: () => void
}) {
    return (
        <div {...builderStyleProps(config.style, 'main')} className="relative z-30 min-w-0 border-b border-neutral-800 bg-neutral-900">
            <div className="mx-auto flex min-h-16 w-full max-w-7xl min-w-0 items-center gap-1.5 px-2 sm:min-h-20 sm:gap-3 sm:px-6 lg:gap-5 lg:px-8">
                <button
                    type="button"
                    aria-label={mobileMenuOpen ? 'Close navigation' : 'Open navigation'}
                    aria-expanded={mobileMenuOpen}
                    aria-controls={mobileMenuId}
                    onClick={onMobileMenuToggle}
                    className="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-neutral-400 transition hover:bg-neutral-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 lg:hidden"
                >
                    {mobileMenuOpen ? (
                        <X className="h-5 w-5" aria-hidden="true" />
                    ) : (
                        <Menu className="h-5 w-5" aria-hidden="true" />
                    )}
                </button>

                <Brand config={config} logoCandidates={logoCandidates} />

                <div className="hidden min-w-0 flex-1 md:block">
                    <SearchBox
                        config={config}
                        popupId={searchPopupId}
                        value={searchQuery}
                        open={searchOpen}
                        onChange={onSearchQueryChange}
                        onToggle={onSearchToggle}
                    />
                </div>

                <HeaderActions
                    config={config}
                    user={user}
                    wishlistCount={wishlistCount}
                    cartCount={cartCount}
                    cartOpen={cartOpen}
                    accountOpen={accountOpen}
                    accountMenuId={accountMenuId}
                    cartDrawerId={cartDrawerId}
                    cartTriggerRef={cartTriggerRef}
                    accountTriggerRef={accountTriggerRef}
                    onAccountToggle={onAccountToggle}
                    onAccountClose={onAccountClose}
                    onCartToggle={onCartToggle}
                />
            </div>
        </div>
    )
}

function Brand({ config, logoCandidates }: { config: HeaderConfig; logoCandidates?: StorefrontDerivativeCandidate[] }) {
    return (
        <Link
            href={config.brand.home_url || '/'}
            aria-label={`${config.brand.name} home`}
            className="flex min-w-0 shrink-0 items-center gap-2.5 rounded-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
        >
            {config.brand.display_mode === 'logo' && config.brand.logo_url ? (
                <BrandLogoImage slot="header" candidates={logoCandidates} key={config.brand.logo_url} url={config.brand.logo_url} name={config.brand.name} className="h-9 w-auto max-w-[96px] object-contain sm:h-10 sm:max-w-[160px] lg:max-w-[220px]" />
            ) : config.brand.display_mode ? (
                <span className="max-w-[96px] truncate text-sm font-black tracking-tight text-white sm:max-w-[160px] sm:text-lg lg:max-w-64 lg:text-xl" title={config.brand.name}>
                    {config.brand.name}<span className="text-indigo-500">{config.brand.accent ?? ''}</span>
                </span>
            ) : (<>
            {config.brand.logo_url ? (
                <span className="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-white sm:h-10 sm:w-10">
                    <img
                        src={config.brand.logo_url}
                        alt=""
                        className="h-full w-full object-contain"
                    />
                </span>
            ) : (
                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-tr from-indigo-600 to-violet-500 text-sm font-black text-white shadow-lg shadow-indigo-600/20 sm:h-10 sm:w-10">
                    {config.brand.fallback_mark || 'A'}
                </span>
            )}

            <span className="hidden max-w-48 truncate whitespace-nowrap text-xl font-black tracking-tight text-white lg:inline xl:max-w-64">
                {config.brand.name}
                <span className="text-indigo-500">{config.brand.accent ?? ''}</span>
            </span>
            </>)}
        </Link>
    )
}

function SearchBox({
    config,
    popupId,
    value,
    open,
    onChange,
    onToggle,
}: {
    config: HeaderConfig
    popupId: string
    value: string
    open: boolean
    onChange: (value: string) => void
    onToggle: () => void
}) {
    const [productSuggestions, setProductSuggestions] = useState<StorefrontSearchSuggestion[]>([])
    const [suggestionsLoading, setSuggestionsLoading] = useState(false)
    const [suggestionsFailed, setSuggestionsFailed] = useState(false)
    const requestController = useRef<AbortController | null>(null)

    const configuredSuggestions = config.search.trending_searches.filter(
        (item) => item.trim() !== '',
    )
    const normalizedQuery = value.trim()
    const liveSearchEnabled = config.search.suggestions_enabled && normalizedQuery.length >= 2

    useEffect(() => {
        requestController.current?.abort()

        if (!config.search.suggestions_enabled || normalizedQuery.length < 2) {
            return
        }

        const timeout = window.setTimeout(() => {
            const controller = new AbortController()

            requestController.current = controller
            setSuggestionsLoading(true)
            setSuggestionsFailed(false)

            const params = new URLSearchParams({
                q: normalizedQuery,
            })

            void fetch(`/products/search-suggestions?${params.toString()}`, {
                headers: {
                    Accept: 'application/json',
                },
                signal: controller.signal,
            })
                .then(async (response) => {
                    if (!response.ok) {
                        throw new Error('Search suggestions failed.')
                    }

                    return (await response.json()) as {
                        data: StorefrontSearchSuggestion[]
                    }
                })
                .then((payload) => {
                    if (!controller.signal.aborted) {
                        setProductSuggestions(payload.data)
                    }
                })
                .catch((error: unknown) => {
                    if (controller.signal.aborted) {
                        return
                    }

                    if (error instanceof DOMException && error.name === 'AbortError') {
                        return
                    }

                    setProductSuggestions([])
                    setSuggestionsFailed(true)
                })
                .finally(() => {
                    if (!controller.signal.aborted) {
                        setSuggestionsLoading(false)
                    }
                })
        }, 250)

        return () => {
            window.clearTimeout(timeout)
            requestController.current?.abort()
        }
    }, [normalizedQuery, config.search.suggestions_enabled])

    if (!config.search.enabled) {
        return null
    }

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault()

        if (normalizedQuery === '') {
            return
        }

        if (open) {
            onToggle()
        }

        router.get(
            '/products',
            {
                q: normalizedQuery,
            },
            {
                preserveScroll: false,
            },
        )
    }

    const searchFor = (query: string) => {
        const normalized = query.trim()

        if (normalized === '') {
            return
        }

        onChange(normalized)

        if (open) {
            onToggle()
        }

        router.get(
            '/products',
            {
                q: normalized,
            },
            {
                preserveScroll: false,
            },
        )
    }

    const productUrl = (slug: string) => `/products/${encodeURIComponent(slug)}`

    const searchStatus = !liveSearchEnabled
        ? configuredSuggestions.length > 0
            ? `${configuredSuggestions.length} trending searches available.`
            : 'No trending searches configured.'
        : suggestionsLoading
          ? 'Loading product suggestions.'
          : suggestionsFailed
            ? 'Search suggestions are temporarily unavailable.'
            : productSuggestions.length > 0
              ? `${productSuggestions.length} product suggestions available.`
              : 'No matching products found.'

    return (
        <div className="relative mx-auto min-w-0 max-w-xl">
            <form
                role="search"
                onSubmit={submit}
                className={[
                    'flex min-h-11 w-full min-w-0 items-center gap-2 rounded-xl border bg-neutral-950 px-3 transition focus-within:ring-2 focus-within:ring-indigo-500 sm:gap-3 sm:px-4',
                    open ? 'border-indigo-500' : 'border-neutral-700 hover:border-neutral-600',
                ].join(' ')}
            >
                <Search className="h-4 w-4 shrink-0 text-neutral-500" aria-hidden="true" />

                <input
                    type="search"
                    role="combobox"
                    aria-label="Search products"
                    aria-expanded={open && config.search.suggestions_enabled}
                    aria-controls={popupId}
                    aria-autocomplete="list"
                    value={value}
                    placeholder={config.search.placeholder}
                    autoComplete="off"
                    onFocus={() => {
                        if (!open) {
                            onToggle()
                        }
                    }}
                    onChange={(event) => onChange(event.target.value)}
                    className="min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-white outline-none placeholder:text-neutral-500 focus:ring-0"
                />

                {value !== '' && (
                    <button
                        type="button"
                        aria-label="Clear search"
                        onClick={() => onChange('')}
                        className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-neutral-500 transition hover:bg-neutral-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    >
                        <X className="h-3.5 w-3.5" aria-hidden="true" />
                    </button>
                )}

                <button
                    type="submit"
                    className="inline-flex min-h-9 shrink-0 items-center justify-center rounded-lg bg-indigo-600 px-3 text-xs font-semibold text-white transition hover:bg-indigo-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400"
                >
                    Search
                </button>
            </form>

            <span className="sr-only" role="status" aria-live="polite">
                {open && config.search.suggestions_enabled ? searchStatus : ''}
            </span>

            {open && config.search.suggestions_enabled && (
                <div
                    id={popupId}
                    role="listbox"
                    aria-label="Search suggestions"
                    className="absolute left-0 right-0 top-full z-50 mt-2 max-h-[min(28rem,70vh)] overflow-y-auto overscroll-contain rounded-xl border border-neutral-700 bg-neutral-900 shadow-2xl"
                >
                    <div className="p-4">
                        <div className="flex items-center justify-between gap-3">
                            <p className="text-[10px] font-bold uppercase tracking-[0.12em] text-neutral-500">
                                {liveSearchEnabled
                                    ? 'Product Suggestions'
                                    : config.search.suggestion_heading}
                            </p>

                            <button
                                type="button"
                                onClick={onToggle}
                                aria-label="Close search suggestions"
                                className="inline-flex h-9 w-9 items-center justify-center rounded-lg text-neutral-500 transition hover:bg-neutral-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            >
                                <X className="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                        </div>

                        {!liveSearchEnabled ? (
                            configuredSuggestions.length > 0 ? (
                                <div className="mt-3 flex flex-wrap gap-2">
                                    {configuredSuggestions.map((item, index) => (
                                        <button
                                            key={`${item}-${index}`}
                                            type="button"
                                            role="option"
                                            aria-selected="false"
                                            onClick={() => searchFor(item)}
                                            className="max-w-full truncate rounded-full border border-neutral-700 bg-neutral-800 px-2.5 py-1.5 text-[10px] font-medium text-neutral-300 transition hover:border-indigo-500 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                        >
                                            {item}
                                        </button>
                                    ))}
                                </div>
                            ) : (
                                <p className="mt-3 text-xs text-neutral-500">
                                    No trending searches configured.
                                </p>
                            )
                        ) : suggestionsLoading ? (
                            <div className="mt-3 space-y-2" role="status" aria-live="polite">
                                <span className="sr-only">Loading search suggestions</span>

                                {[0, 1, 2].map((item) => (
                                    <div
                                        key={item}
                                        className="h-10 animate-pulse rounded-lg bg-neutral-800"
                                        aria-hidden="true"
                                    />
                                ))}
                            </div>
                        ) : suggestionsFailed ? (
                            <p className="mt-3 text-xs text-neutral-500" role="status">
                                Suggestions are temporarily unavailable.
                            </p>
                        ) : productSuggestions.length > 0 ? (
                            <div className="mt-3 space-y-1">
                                {productSuggestions.map((product) => (
                                    <Link
                                        key={product.id}
                                        href={productUrl(product.slug)}
                                        role="option"
                                        aria-selected="false"
                                        onClick={() => {
                                            if (open) {
                                                onToggle()
                                            }
                                        }}
                                        className="flex min-h-11 min-w-0 items-center rounded-lg px-3 text-sm font-medium text-neutral-200 transition hover:bg-neutral-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                    >
                                        <Search
                                            className="mr-3 h-3.5 w-3.5 shrink-0 text-neutral-500"
                                            aria-hidden="true"
                                        />
                                        <span className="min-w-0 truncate">{product.name}</span>
                                    </Link>
                                ))}

                                <button
                                    type="button"
                                    onClick={() => searchFor(value)}
                                    className="mt-2 flex min-h-11 w-full items-center justify-center rounded-lg border border-neutral-700 px-3 text-xs font-semibold text-neutral-300 transition hover:bg-neutral-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                >
                                    View all results
                                </button>
                            </div>
                        ) : (
                            <div className="mt-3">
                                <p className="text-xs text-neutral-500" role="status">
                                    No matching products found.
                                </p>

                                <button
                                    type="button"
                                    onClick={() => searchFor(value)}
                                    className="mt-3 min-h-10 text-xs font-semibold text-indigo-400 transition hover:text-indigo-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                >
                                    Search all products
                                </button>
                            </div>
                        )}
                    </div>
                </div>
            )}
        </div>
    )
}

function HeaderActions({
    config,
    user,
    wishlistCount,
    cartCount,
    cartOpen,
    accountOpen,
    accountMenuId,
    cartDrawerId,
    cartTriggerRef,
    accountTriggerRef,
    onAccountToggle,
    onAccountClose,
    onCartToggle,
}: {
    config: HeaderConfig
    user: StorefrontAuthUser | null
    wishlistCount: number
    cartCount: number
    cartOpen: boolean
    accountOpen: boolean
    accountMenuId: string
    cartDrawerId: string
    cartTriggerRef: RefObject<HTMLButtonElement>
    accountTriggerRef: RefObject<HTMLButtonElement>
    onAccountToggle: () => void
    onAccountClose: (restoreFocus?: boolean) => void
    onCartToggle: () => void
}) {
    const accountContainerRef = useRef<HTMLDivElement>(null)
    const wishlistUrl = config.actions.wishlist.url.trim()
    const resolvedWishlistUrl =
        wishlistUrl === '' || wishlistUrl === '#' ? '/wishlist' : wishlistUrl

    useEffect(() => {
        if (!accountOpen) {
            return
        }

        const handlePointerDown = (event: PointerEvent) => {
            const target = event.target

            if (!(target instanceof Node)) {
                return
            }

            if (!accountContainerRef.current?.contains(target)) {
                onAccountClose(false)
            }
        }

        document.addEventListener('pointerdown', handlePointerDown)

        return () => {
            document.removeEventListener('pointerdown', handlePointerDown)
        }
    }, [accountOpen, onAccountClose])

    return (
        <div className="ml-auto flex shrink-0 items-center gap-1 sm:gap-2">
            {config.actions.wishlist.enabled && (
                <Link
                    href={resolvedWishlistUrl}
                    aria-label={wishlistCount > 0 ? `Wishlist, ${wishlistCount} items` : 'Wishlist'}
                    className="relative hidden h-11 w-11 items-center justify-center rounded-xl border border-neutral-800 bg-neutral-950 text-neutral-300 transition hover:border-neutral-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 sm:inline-flex"
                >
                    <Heart
                        className={[
                            'h-4 w-4',
                            wishlistCount > 0 ? 'fill-current text-indigo-400' : '',
                        ].join(' ')}
                        aria-hidden="true"
                    />

                    {wishlistCount > 0 && (
                        <span
                            className="absolute -right-1 -top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-indigo-600 px-1 text-[8px] font-bold text-white"
                            aria-hidden="true"
                        >
                            {wishlistCount > 99 ? '99+' : wishlistCount}
                        </span>
                    )}
                </Link>
            )}

            {config.actions.cart.enabled && (
                <button
                    ref={cartTriggerRef}
                    type="button"
                    onClick={onCartToggle}
                    aria-label={
                        cartCount > 0 ? `Shopping cart, ${cartCount} items` : 'Shopping cart'
                    }
                    aria-expanded={cartOpen}
                    aria-controls={cartDrawerId}
                    aria-haspopup="dialog"
                    className="relative inline-flex h-11 w-11 items-center justify-center rounded-xl border border-neutral-800 bg-neutral-950 text-neutral-300 transition hover:border-neutral-700 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                >
                    <ShoppingBag className="h-4 w-4" aria-hidden="true" />

                    {cartCount > 0 && (
                        <span
                            className="absolute -right-1 -top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-emerald-500 px-1 text-[8px] font-extrabold text-neutral-950"
                            aria-hidden="true"
                        >
                            {cartCount > 99 ? '99+' : cartCount}
                        </span>
                    )}
                </button>
            )}

            {config.actions.account.enabled && (
                <div
                    ref={accountContainerRef}
                    className="relative hidden sm:block"
                    onBlur={(event) => {
                        const nextTarget = event.relatedTarget

                        if (
                            nextTarget instanceof Node &&
                            event.currentTarget.contains(nextTarget)
                        ) {
                            return
                        }

                        if (accountOpen) {
                            onAccountClose(false)
                        }
                    }}
                >
                    <button
                        ref={accountTriggerRef}
                        type="button"
                        aria-label={user ? `Account options for ${user.name}` : 'Account options'}
                        aria-expanded={accountOpen}
                        aria-controls={accountMenuId}
                        aria-haspopup="dialog"
                        onClick={onAccountToggle}
                        onKeyDown={(event) => {
                            if (event.key === 'ArrowDown' && !accountOpen) {
                                event.preventDefault()
                                onAccountToggle()
                            }
                        }}
                        className={[
                            'inline-flex min-h-11 items-center gap-2 rounded-xl border bg-neutral-950 px-2.5 text-neutral-300 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500',
                            accountOpen
                                ? 'border-indigo-500'
                                : 'border-neutral-800 hover:border-neutral-700',
                        ].join(' ')}
                    >
                        {user ? (
                            <span
                                className="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-indigo-600 text-[9px] font-black text-white"
                                aria-hidden="true"
                            >
                                {accountInitials(user.name)}
                            </span>
                        ) : (
                            <UserRound className="h-4 w-4" aria-hidden="true" />
                        )}

                        <ChevronDown
                            className={[
                                'h-3.5 w-3.5 text-neutral-500 transition-transform',
                                accountOpen ? 'rotate-180' : '',
                            ].join(' ')}
                            aria-hidden="true"
                        />
                    </button>

                    {accountOpen && (
                        <AccountMenu
                            id={accountMenuId}
                            config={config}
                            user={user}
                            wishlistCount={wishlistCount}
                            onClose={onAccountClose}
                        />
                    )}
                </div>
            )}

            <AppearanceSwitcher className="mwt-header-appearance" />
        </div>
    )
}

type CartDrawerComponent = typeof import('./CartDrawerRuntime').default
let loadedCartDrawer: CartDrawerComponent | null = null
let pendingCartDrawer: Promise<CartDrawerComponent> | null = null

function loadCartDrawer(): Promise<CartDrawerComponent> {
    if (loadedCartDrawer) {
        return Promise.resolve(loadedCartDrawer)
    }
    if (!pendingCartDrawer) {
        pendingCartDrawer = import('./CartDrawerRuntime').then(({ default: Drawer }) => {
            loadedCartDrawer = Drawer
            return Drawer
        }).finally(() => { pendingCartDrawer = null })
    }
    return pendingCartDrawer
}

function CartDrawer({ id, cart, onClose }: {
    id: string
    cart: StorefrontCart
    onClose: () => void
}) {
    const [Drawer, setDrawer] = useState<CartDrawerComponent | null>(() => loadedCartDrawer)
    const [failed, setFailed] = useState(false)
    const loadingRef = useRef<HTMLElement | null>(null)

    useEffect(() => {
        if (Drawer) {
            return
        }
        let active = true
        loadingRef.current?.focus()
        void loadCartDrawer().then(
            component => { if (active) setDrawer(() => component) },
            () => { if (active) setFailed(true) },
        )
        return () => { active = false }
    }, [Drawer])

    if (Drawer) {
        return <Drawer id={id} cart={cart} onClose={onClose} />
    }

    return (
        <div className="fixed inset-0 z-[100] overflow-hidden">
            <button type="button" aria-label="Close cart" onClick={onClose} className="absolute inset-0 bg-black/60" />
            <aside ref={loadingRef} id={id} role="dialog" aria-modal="true" aria-labelledby="cart-drawer-title" tabIndex={-1}
                className="absolute right-0 top-0 flex h-full w-full max-w-md min-w-0 flex-col overflow-hidden border-l border-neutral-800 bg-neutral-950 shadow-2xl outline-none">
                <div className="flex shrink-0 items-center justify-between gap-4 border-b border-neutral-800 px-4 py-4 sm:px-5">
                    <h2 id="cart-drawer-title" className="truncate text-sm font-bold text-white">Your Cart</h2>
                    <button type="button" onClick={onClose} aria-label="Close cart drawer" className="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-neutral-800 text-neutral-400 transition hover:bg-neutral-900 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                        <X className="h-4 w-4" aria-hidden="true" />
                    </button>
                </div>
                <div className="flex min-h-0 flex-1 items-center justify-center overflow-y-auto px-6 py-8 text-center">
                    <div className="max-w-xs">
                        <p role={failed ? 'alert' : 'status'} className="mt-2 text-sm leading-6 text-neutral-500">
                            {failed ? 'Unable to load the cart drawer. Open the cart page to continue.' : 'Loading your cart…'}
                        </p>
                        <Link href={route('cart.show')} onClick={onClose} className="mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-neutral-700 px-4 text-sm font-semibold text-white transition hover:bg-neutral-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400">View cart</Link>
                    </div>
                </div>
            </aside>
        </div>
    )
}

function AccountMenu({
    id,
    config,
    user,
    wishlistCount,
    onClose,
}: {
    id: string
    config: HeaderConfig
    user: StorefrontAuthUser | null
    wishlistCount: number
    onClose: (restoreFocus?: boolean) => void
}) {
    const dialogRef = useRef<HTMLDivElement>(null)
    const titleId = `${id}-title`
    const links = config.actions.account.menu_links.filter((link) => link.label.trim() !== '')
    const loginUrl = resolveGuestAccountUrl(config.actions.account.guest_login_url, '/login')
    const registerUrl = resolveGuestAccountUrl(
        config.actions.account.guest_register_url,
        '/register',
    )
    const emailVerified = user?.email_verified_at != null

    useEffect(() => {
        dialogRef.current?.focus()
    }, [])

    const signOut = () => {
        onClose(false)

        router.post(
            route('logout'),
            {},
            {
                preserveScroll: false,
            },
        )
    }

    return (
        <div
            ref={dialogRef}
            id={id}
            role="dialog"
            aria-modal={false}
            aria-labelledby={titleId}
            tabIndex={-1}
            className="absolute right-0 top-full z-50 mt-2 w-[min(18rem,calc(100vw-1rem))] overflow-hidden rounded-xl border border-neutral-700 bg-neutral-900 shadow-2xl outline-none"
        >
            <h2 id={titleId} className="sr-only">
                Account options
            </h2>
            <div className="flex items-start justify-between gap-3 border-b border-neutral-800 p-4">
                <div className="min-w-0">
                    {user ? (
                        <div className="flex min-w-0 items-center gap-3">
                            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-indigo-600 text-xs font-bold text-white">
                                {accountInitials(user.name)}
                            </span>

                            <div className="min-w-0">
                                <p
                                    className="truncate text-sm font-semibold text-white"
                                    title={user.name}
                                >
                                    {user.name}
                                </p>

                                <p
                                    className="mt-0.5 truncate text-[11px] text-neutral-500"
                                    title={user.email}
                                >
                                    {user.email}
                                </p>

                                <span
                                    className={[
                                        'mt-2 inline-flex rounded-full border px-2 py-0.5 text-[9px] font-bold uppercase tracking-wide',
                                        emailVerified
                                            ? 'border-emerald-500/20 bg-emerald-500/10 text-emerald-300'
                                            : 'border-amber-500/20 bg-amber-500/10 text-amber-300',
                                    ].join(' ')}
                                >
                                    {emailVerified ? 'Verified customer' : 'Verification required'}
                                </span>
                            </div>
                        </div>
                    ) : (
                        <>
                            <p className="text-sm font-semibold text-white">Welcome</p>
                            <p className="mt-1 max-w-48 text-[11px] leading-4 text-neutral-500">
                                Sign in to view your customer dashboard, orders, and invoices.
                            </p>
                        </>
                    )}
                </div>

                <button
                    type="button"
                    onClick={() => onClose(true)}
                    aria-label="Close account popup"
                    className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-neutral-500 transition hover:bg-neutral-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                >
                    <X className="h-3.5 w-3.5" aria-hidden="true" />
                </button>
            </div>

            {user && (
                <div className="border-b border-neutral-800 p-2">
                    <Link
                        href={
                            emailVerified
                                ? route('customer.dashboard')
                                : route('verification.notice')
                        }
                        onClick={() => onClose(false)}
                        className="flex min-h-10 w-full min-w-0 items-center justify-center truncate rounded-lg bg-indigo-600 px-3 text-xs font-semibold text-white transition hover:bg-indigo-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400"
                    >
                        {emailVerified ? 'Customer dashboard' : 'Verify email'}
                    </Link>

                    <div
                        className={[
                            'mt-2 grid gap-2',
                            emailVerified ? 'grid-cols-3' : 'grid-cols-2',
                        ].join(' ')}
                        aria-label="Customer account shortcuts"
                    >
                        {emailVerified && (
                            <Link
                                href={route('customer.orders.index')}
                                onClick={() => onClose(false)}
                                className="flex min-h-16 min-w-0 flex-col items-center justify-center rounded-lg border border-neutral-700 px-2 py-2 text-center text-neutral-300 transition hover:bg-neutral-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            >
                                <ShoppingBag className="h-4 w-4" aria-hidden="true" />
                                <span className="mt-1 max-w-full truncate text-[10px] font-semibold">
                                    Orders
                                </span>
                            </Link>
                        )}

                        <Link
                            href={route('wishlist.index')}
                            onClick={() => onClose(false)}
                            aria-label={
                                wishlistCount > 0 ? `Wishlist, ${wishlistCount} items` : 'Wishlist'
                            }
                            className="relative flex min-h-16 min-w-0 flex-col items-center justify-center rounded-lg border border-neutral-700 px-2 py-2 text-center text-neutral-300 transition hover:bg-neutral-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                        >
                            <Heart
                                className={[
                                    'h-4 w-4',
                                    wishlistCount > 0 ? 'fill-current text-indigo-400' : '',
                                ].join(' ')}
                                aria-hidden="true"
                            />

                            {wishlistCount > 0 && (
                                <span
                                    className="absolute right-2 top-2 flex h-4 min-w-4 items-center justify-center rounded-full bg-indigo-600 px-1 text-[8px] font-bold text-white"
                                    aria-hidden="true"
                                >
                                    {wishlistCount > 99 ? '99+' : wishlistCount}
                                </span>
                            )}

                            <span className="mt-1 max-w-full truncate text-[10px] font-semibold">
                                Wishlist
                            </span>
                        </Link>

                        <Link
                            href={route('profile.edit')}
                            onClick={() => onClose(false)}
                            className="flex min-h-16 min-w-0 flex-col items-center justify-center rounded-lg border border-neutral-700 px-2 py-2 text-center text-neutral-300 transition hover:bg-neutral-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                        >
                            <UserRound className="h-4 w-4" aria-hidden="true" />
                            <span className="mt-1 max-w-full truncate text-[10px] font-semibold">
                                Profile
                            </span>
                        </Link>
                    </div>
                </div>
            )}

            {user ? (
                emailVerified ? (
                    <div className="max-h-64 overflow-y-auto overscroll-contain p-2">
                        {links.map((link, index) => (
                            <Link
                                key={`${link.label}-${index}`}
                                href={link.url || '#'}
                                onClick={() => onClose(false)}
                                title={link.label}
                                className="flex min-h-10 min-w-0 items-center rounded-lg px-3 text-xs font-medium text-neutral-300 transition hover:bg-neutral-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            >
                                <span className="min-w-0 truncate">{link.label}</span>
                            </Link>
                        ))}

                        {links.length === 0 && (
                            <p className="px-3 py-2 text-xs text-neutral-500">
                                No additional account links configured.
                            </p>
                        )}
                    </div>
                ) : (
                    <div className="p-3">
                        <div className="rounded-lg border border-amber-500/20 bg-amber-500/10 p-3">
                            <p className="text-xs font-semibold text-amber-200">
                                Verify your email to unlock the customer area
                            </p>

                            <p className="mt-1 text-[11px] leading-5 text-amber-200/70">
                                Orders, addresses, and other protected customer pages become
                                available after verification.
                            </p>
                        </div>
                    </div>
                )
            ) : (
                <div className="p-3">
                    <div className="rounded-lg border border-neutral-800 bg-neutral-950/70 p-3">
                        <p className="text-xs font-semibold text-neutral-200">
                            Your account keeps shopping organized
                        </p>

                        <p className="mt-1 text-[11px] leading-5 text-neutral-500">
                            Sign in to access your customer area and keep order information in one
                            place.
                        </p>
                    </div>

                    <Link
                        href="/forgot-password"
                        onClick={() => onClose(false)}
                        className="mt-2 inline-flex min-h-9 items-center rounded-lg px-2 text-[11px] font-semibold text-indigo-400 transition hover:text-indigo-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    >
                        Forgot your password?
                    </Link>
                </div>
            )}

            {user ? (
                <div className="border-t border-neutral-800 p-2">
                    <button
                        type="button"
                        onClick={signOut}
                        className="flex min-h-10 w-full items-center justify-center rounded-lg border border-red-500/20 bg-red-500/10 px-3 text-xs font-semibold text-red-300 transition hover:bg-red-500/20 hover:text-red-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-400"
                    >
                        Sign out
                    </button>
                </div>
            ) : (
                <div className="grid grid-cols-2 gap-2 border-t border-neutral-800 p-2">
                    <Link
                        href={loginUrl}
                        onClick={() => onClose(false)}
                        className="flex min-h-10 min-w-0 items-center justify-center truncate rounded-lg border border-neutral-700 px-2 text-xs font-semibold text-neutral-300 transition hover:bg-neutral-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    >
                        Sign in
                    </Link>

                    <Link
                        href={registerUrl}
                        onClick={() => onClose(false)}
                        className="flex min-h-10 min-w-0 items-center justify-center truncate rounded-lg bg-white px-2 text-xs font-bold text-neutral-950 transition hover:bg-neutral-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    >
                        Register
                    </Link>
                </div>
            )}
        </div>
    )
}

function DesktopNavigation({
    config,
    megaMenuId,
    megaMenuOpen,
    onMegaMenuToggle,
}: {
    config: HeaderConfig
    megaMenuId: string
    megaMenuOpen: boolean
    onMegaMenuToggle: () => void
}) {
    if (!config.navigation.enabled) {
        return null
    }

    return (
        <div {...builderStyleProps(config.style, 'navigation')} className="hidden min-w-0 border-b border-neutral-800 bg-neutral-950 lg:block">
            <div className="mx-auto flex min-h-12 w-full max-w-7xl min-w-0 items-center gap-5 px-4 sm:px-6 lg:px-8 xl:gap-7">
                {config.mega_menu.enabled && (
                    <button
                        type="button"
                        aria-expanded={megaMenuOpen}
                        aria-controls={megaMenuId}
                        aria-haspopup="true"
                        onClick={onMegaMenuToggle}
                        className={[
                            'inline-flex min-h-10 shrink-0 items-center gap-2 rounded-lg px-3 text-xs font-bold text-white transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500',
                            megaMenuOpen ? 'bg-violet-600' : 'bg-indigo-600 hover:bg-indigo-500',
                        ].join(' ')}
                    >
                        {megaMenuOpen ? (
                            <X className="h-4 w-4" aria-hidden="true" />
                        ) : (
                            <Menu className="h-4 w-4" aria-hidden="true" />
                        )}

                        <span className="max-w-40 truncate">
                            {config.navigation.mega_menu_label}
                        </span>

                        <ChevronDown
                            className={[
                                'h-3.5 w-3.5 shrink-0 transition-transform',
                                megaMenuOpen ? 'rotate-180' : '',
                            ].join(' ')}
                            aria-hidden="true"
                        />
                    </button>
                )}

                <nav
                    aria-label="Primary navigation"
                    className="flex min-w-0 flex-1 items-center gap-5 overflow-hidden xl:gap-7"
                >
                    {config.navigation.links
                        .filter((link) => link.label.trim() !== '')
                        .map((link, index) => (
                            <Link
                                key={`${link.label}-${index}`}
                                href={link.url || '#'}
                                title={link.label}
                                className={[
                                    'max-w-40 shrink-0 truncate whitespace-nowrap rounded-sm text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500',
                                    link.style === 'highlight'
                                        ? 'text-amber-400 hover:text-amber-300'
                                        : 'text-neutral-300 hover:text-white',
                                ].join(' ')}
                            >
                                {link.label}
                            </Link>
                        ))}
                </nav>
            </div>
        </div>
    )
}

const megaNavigation = createSectionFamilyResource(() => import('./MegaMenuRuntime'))
const mobileNavigation = createSectionFamilyResource(() => import('./MobileMenuRuntime'))

type MegaNavigationProps = Parameters<typeof import('./MegaMenuRuntime').default>[0]
type MobileNavigationProps = Parameters<typeof import('./MobileMenuRuntime').default>[0]

function NavigationPending({ id, mobile, failed = false }: { id: string; mobile: boolean; failed?: boolean }) {
    return (
        <div id={id} className={mobile ? 'p-3 lg:hidden' : 'hidden p-3 lg:block'}>
            <p role={failed ? 'alert' : 'status'}>
                {failed ? 'Unable to load navigation. Reload the page to try again.' : 'Loading navigation…'}
            </p>
            {failed && <button type="button" onClick={() => window.location.reload()}>Reload page</button>}
        </div>
    )
}

function DeferredMegaMenu(props: MegaNavigationProps) {
    const result = megaNavigation.read()
    if ('failed' in result) return <NavigationPending id={props.id} mobile={false} failed />
    const Menu = result.value.default
    return <Menu {...props} />
}

function DeferredMobileMenu(props: MobileNavigationProps) {
    const result = mobileNavigation.read()
    if ('failed' in result) return <NavigationPending id={props.id} mobile failed />
    const Menu = result.value.default
    return <Menu {...props} />
}
