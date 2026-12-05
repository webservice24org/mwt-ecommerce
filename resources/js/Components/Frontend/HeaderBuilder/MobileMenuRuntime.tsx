import { builderStyleProps } from '@/lib/builderStyle'
import type { HeaderConfig } from '@/types/header-builder'
import { Link, router } from '@inertiajs/react'
import { ChevronDown, Heart, Search, ShoppingBag, UserRound, X } from 'lucide-react'
import type { FormEvent } from 'react'
import type { StorefrontAuthUser, StorefrontCategoryMenu } from '@/types/storefront'
import { accountInitials, resolveGuestAccountUrl } from './headerAccountHelpers'

export default function MobileMenu({
    id,
    config,
    user,
    wishlistCount,
    categories,
    searchQuery,
    onSearchQueryChange,
    onClose,
}: {
    id: string
    config: HeaderConfig
    user: StorefrontAuthUser | null
    wishlistCount: number
    categories: StorefrontCategoryMenu
    searchQuery: string
    onSearchQueryChange: (value: string) => void
    onClose: () => void
}) {
    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault()

        const query = searchQuery.trim()

        if (query === '') {
            return
        }

        onClose()

        router.get(
            '/products',
            {
                q: query,
            },
            {
                preserveScroll: false,
            },
        )
    }

    return (
        <div
            id={id}
            {...builderStyleProps(config.style, 'navigation')}
            className="max-h-[calc(100dvh-4rem)] min-w-0 overflow-y-auto overscroll-contain border-b border-neutral-800 bg-neutral-950 p-3 sm:p-4 lg:hidden"
        >
            <div className="mx-auto w-full max-w-7xl min-w-0">
                <div className="mb-4 flex min-w-0 items-center justify-between gap-3">
                    <div className="min-w-0">
                        <p className="text-[10px] font-bold uppercase tracking-[0.1em] text-neutral-500">
                            Menu
                        </p>
                        <p className="mt-1 truncate text-sm font-semibold text-white">
                            Browse store
                        </p>
                    </div>

                    <button
                        type="button"
                        aria-label="Close navigation"
                        onClick={onClose}
                        className="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-neutral-800 bg-neutral-900 text-neutral-400 transition hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    >
                        <X className="h-4 w-4" aria-hidden="true" />
                    </button>
                </div>

                {config.mobile.search_enabled && (
                    <form
                        role="search"
                        onSubmit={submitSearch}
                        className="mb-4 flex min-h-11 min-w-0 items-center gap-2 rounded-xl border border-neutral-800 bg-neutral-900 px-3 focus-within:border-indigo-500 focus-within:ring-2 focus-within:ring-indigo-500/20"
                    >
                        <Search className="h-4 w-4 shrink-0 text-neutral-500" aria-hidden="true" />

                        <input
                            type="search"
                            aria-label="Search products"
                            value={searchQuery}
                            placeholder={config.mobile.search_placeholder}
                            autoComplete="off"
                            onChange={(event) => onSearchQueryChange(event.target.value)}
                            className="min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-white outline-none placeholder:text-neutral-500 focus:ring-0"
                        />

                        <button
                            type="submit"
                            aria-label="Search products"
                            className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-indigo-600 text-white transition hover:bg-indigo-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400"
                        >
                            <Search className="h-4 w-4" aria-hidden="true" />
                        </button>
                    </form>
                )}

                <nav aria-label="Mobile navigation" className="min-w-0 space-y-2">
                    {categories.length > 0 && (
                        <section className="mb-4 min-w-0">
                            <p className="mb-2 text-[10px] font-bold uppercase tracking-[0.1em] text-neutral-500">
                                Categories
                            </p>

                            <div className="space-y-2">
                                {categories.map((category) => (
                                    <div
                                        key={category.id}
                                        className="min-w-0 overflow-hidden rounded-xl border border-neutral-800 bg-neutral-900"
                                    >
                                        <Link
                                            href={`/category/${encodeURIComponent(category.slug)}`}
                                            onClick={onClose}
                                            title={category.name}
                                            className="flex min-h-11 min-w-0 items-center justify-between gap-3 px-3 text-sm font-semibold text-white transition hover:bg-neutral-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                        >
                                            <span className="min-w-0 truncate">
                                                {category.name}
                                            </span>
                                            <ChevronDown
                                                className="-rotate-90 h-3.5 w-3.5 shrink-0 text-neutral-600"
                                                aria-hidden="true"
                                            />
                                        </Link>

                                        {category.children.length > 0 && (
                                            <div className="border-t border-neutral-800 px-2 py-2">
                                                {category.children.map((child) => (
                                                    <Link
                                                        key={child.id}
                                                        href={`/category/${encodeURIComponent(child.slug)}`}
                                                        onClick={onClose}
                                                        title={child.name}
                                                        className="flex min-h-10 min-w-0 items-center rounded-lg px-3 text-xs text-neutral-400 transition hover:bg-neutral-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                                    >
                                                        <span className="min-w-0 truncate">
                                                            {child.name}
                                                        </span>
                                                    </Link>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                ))}
                            </div>
                        </section>
                    )}

                    {config.mobile.menu_links
                        .filter((link) => link.label.trim() !== '')
                        .map((link, index) => (
                            <Link
                                key={`${link.label}-${index}`}
                                href={link.url || '#'}
                                onClick={onClose}
                                title={link.label}
                                className={[
                                    'flex min-h-11 min-w-0 items-center justify-between rounded-xl px-3 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500',
                                    link.style === 'primary'
                                        ? 'bg-indigo-600 text-white hover:bg-indigo-500'
                                        : link.style === 'highlight'
                                          ? 'border border-amber-500/30 bg-amber-500/10 text-amber-400 hover:bg-amber-500/20'
                                          : 'border border-neutral-800 bg-neutral-900 text-neutral-300 hover:bg-neutral-800',
                                ].join(' ')}
                            >
                                <span className="min-w-0 truncate">{link.label}</span>
                                <ChevronDown
                                    className="-rotate-90 h-3.5 w-3.5 shrink-0 opacity-60"
                                    aria-hidden="true"
                                />
                            </Link>
                        ))}
                </nav>

                {config.actions.account.enabled && (
                    <MobileAccountSection
                        config={config}
                        user={user}
                        wishlistCount={wishlistCount}
                        onClose={onClose}
                    />
                )}
            </div>
        </div>
    )
}

function MobileAccountSection({
    config,
    user,
    wishlistCount,
    onClose,
}: {
    config: HeaderConfig
    user: StorefrontAuthUser | null
    wishlistCount: number
    onClose: () => void
}) {
    const loginUrl = resolveGuestAccountUrl(config.actions.account.guest_login_url, '/login')
    const registerUrl = resolveGuestAccountUrl(
        config.actions.account.guest_register_url,
        '/register',
    )
    const emailVerified = user?.email_verified_at != null

    const signOut = () => {
        onClose()

        router.post(
            route('logout'),
            {},
            {
                preserveScroll: false,
            },
        )
    }

    return (
        <section
            aria-labelledby="mobile-account-heading"
            data-mwt-style-exempt
            className="mt-5 min-w-0 border-t border-neutral-800 pt-5"
        >
            <div className="mb-3 min-w-0">
                <p className="text-[10px] font-bold uppercase tracking-[0.1em] text-neutral-500">
                    Account
                </p>

                <h2
                    id="mobile-account-heading"
                    className="mt-1 truncate text-sm font-semibold text-white"
                >
                    {user ? 'Your customer account' : 'Sign in to your account'}
                </h2>
            </div>

            {user ? (
                <div className="min-w-0 space-y-3">
                    <div className="flex min-w-0 items-center gap-3 rounded-2xl border border-neutral-800 bg-neutral-900 p-3.5">
                        <span
                            className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-indigo-600 text-xs font-bold text-white"
                            aria-hidden="true"
                        >
                            {accountInitials(user.name)}
                        </span>

                        <div className="min-w-0 flex-1">
                            <p
                                className="truncate text-sm font-semibold text-white"
                                title={user.name}
                            >
                                {user.name}
                            </p>

                            <p
                                className="mt-0.5 truncate text-xs text-neutral-500"
                                title={user.email}
                            >
                                {user.email}
                            </p>

                            <span
                                className={[
                                    'mt-2 inline-flex max-w-full rounded-full border px-2 py-0.5 text-[9px] font-bold uppercase tracking-wide',
                                    emailVerified
                                        ? 'border-emerald-500/20 bg-emerald-500/10 text-emerald-300'
                                        : 'border-amber-500/20 bg-amber-500/10 text-amber-300',
                                ].join(' ')}
                            >
                                <span className="truncate">
                                    {emailVerified ? 'Verified customer' : 'Verification required'}
                                </span>
                            </span>
                        </div>
                    </div>

                    {!emailVerified && (
                        <div
                            role="status"
                            className="rounded-2xl border border-amber-500/20 bg-amber-500/10 p-3.5"
                        >
                            <p className="text-xs font-semibold text-amber-200">
                                Verify your email to unlock orders and the full customer area.
                            </p>

                            <p className="mt-1 text-[11px] leading-5 text-amber-200/70">
                                Wishlist and profile remain available while verification is pending.
                            </p>
                        </div>
                    )}

                    <Link
                        href={
                            emailVerified
                                ? route('customer.dashboard')
                                : route('verification.notice')
                        }
                        onClick={onClose}
                        className="flex min-h-12 w-full min-w-0 items-center justify-center truncate rounded-xl bg-indigo-600 px-4 text-sm font-semibold text-white transition hover:bg-indigo-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400"
                    >
                        {emailVerified ? 'Open customer dashboard' : 'Verify email'}
                    </Link>

                    <div
                        className={[
                            'grid min-w-0 gap-2',
                            emailVerified ? 'grid-cols-3' : 'grid-cols-2',
                        ].join(' ')}
                        aria-label="Mobile customer shortcuts"
                    >
                        {emailVerified && (
                            <Link
                                href={route('customer.orders.index')}
                                onClick={onClose}
                                className="flex min-h-16 min-w-0 flex-col items-center justify-center rounded-xl border border-neutral-800 bg-neutral-900 px-2 py-2 text-center text-neutral-300 transition hover:bg-neutral-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            >
                                <ShoppingBag className="h-4 w-4" aria-hidden="true" />

                                <span className="mt-1 max-w-full truncate text-[10px] font-semibold">
                                    Orders
                                </span>
                            </Link>
                        )}

                        <Link
                            href={route('wishlist.index')}
                            onClick={onClose}
                            aria-label={
                                wishlistCount > 0 ? `Wishlist, ${wishlistCount} items` : 'Wishlist'
                            }
                            className="relative flex min-h-16 min-w-0 flex-col items-center justify-center rounded-xl border border-neutral-800 bg-neutral-900 px-2 py-2 text-center text-neutral-300 transition hover:bg-neutral-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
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
                            onClick={onClose}
                            className="flex min-h-16 min-w-0 flex-col items-center justify-center rounded-xl border border-neutral-800 bg-neutral-900 px-2 py-2 text-center text-neutral-300 transition hover:bg-neutral-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                        >
                            <UserRound className="h-4 w-4" aria-hidden="true" />

                            <span className="mt-1 max-w-full truncate text-[10px] font-semibold">
                                Profile
                            </span>
                        </Link>
                    </div>

                    <button
                        type="button"
                        onClick={signOut}
                        className="flex min-h-12 w-full items-center justify-center rounded-xl border border-red-500/20 bg-red-500/10 px-4 text-sm font-semibold text-red-300 transition hover:bg-red-500/20 hover:text-red-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-400"
                    >
                        Sign out
                    </button>
                </div>
            ) : (
                <div className="min-w-0 rounded-2xl border border-neutral-800 bg-neutral-900 p-3.5">
                    <div className="flex min-w-0 items-start gap-3">
                        <span
                            className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-neutral-800 text-neutral-300"
                            aria-hidden="true"
                        >
                            <UserRound className="h-4 w-4" />
                        </span>

                        <div className="min-w-0">
                            <p className="text-sm font-semibold text-white">
                                Keep your orders in one place
                            </p>

                            <p className="mt-1 text-xs leading-5 text-neutral-500">
                                Sign in to reach your customer dashboard, orders, invoices, and
                                profile.
                            </p>
                        </div>
                    </div>

                    <div className="mt-4 grid min-w-0 grid-cols-2 gap-2">
                        <Link
                            href={loginUrl}
                            onClick={onClose}
                            className="flex min-h-12 min-w-0 items-center justify-center truncate rounded-xl border border-neutral-700 bg-neutral-950 px-3 text-sm font-semibold text-neutral-200 transition hover:bg-neutral-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                        >
                            Sign in
                        </Link>

                        <Link
                            href={registerUrl}
                            onClick={onClose}
                            className="flex min-h-12 min-w-0 items-center justify-center truncate rounded-xl bg-white px-3 text-sm font-bold text-neutral-950 transition hover:bg-neutral-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                        >
                            Create account
                        </Link>
                    </div>

                    <Link
                        href={route('password.request')}
                        onClick={onClose}
                        className="mt-3 inline-flex min-h-11 items-center rounded-lg px-1 text-xs font-semibold text-indigo-400 transition hover:text-indigo-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                    >
                        Forgot your password?
                    </Link>
                </div>
            )}
        </section>
    )
}
