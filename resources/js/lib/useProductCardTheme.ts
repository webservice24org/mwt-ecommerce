import { usePage } from '@inertiajs/react'
import type { PageProps } from '@/types'
import { storefrontProductCardThemeProps } from '@/lib/productCardTheme'

export function useProductCardTheme() {
    const theme = usePage<PageProps<{ storefrontTheme?: { product_cards?: unknown } | null }>>().props.storefrontTheme
    return storefrontProductCardThemeProps(theme?.product_cards)
}
