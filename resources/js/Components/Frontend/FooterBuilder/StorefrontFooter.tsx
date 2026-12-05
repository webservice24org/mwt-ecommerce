import { Suspense } from 'react'
import { createSectionFamilyResource } from '@/Components/Frontend/PageBuilder/sectionFamilyResource'
import type { StorefrontFooterData } from '@/types/footer-builder'

interface Props {
    footer: StorefrontFooterData | null | undefined
}

const luxe = createSectionFamilyResource(() => import('./LuxeNewsletterFooter'))
const minimal = createSectionFamilyResource(() => import('./MinimalLocalizationFooter'))
const marketplace = createSectionFamilyResource(() => import('./MarketplaceTrustFooter'))

function selectFooter(template: unknown) {
    switch (template) {
        case 'luxe_newsletter':
            return luxe
        case 'minimal_localized':
            return minimal
        case 'marketplace_trust':
            return marketplace
        default:
            return null
    }
}

/** Only the published template is prepared before the initial storefront mount. */
export async function prepareInitialStorefrontFooter(props: unknown): Promise<void> {
    const footer = (props as { storefrontFooter?: { template?: unknown } | null } | null)?.storefrontFooter
    await selectFooter(footer?.template)?.prepare()
}

function SelectedFooter({ footer }: { footer: StorefrontFooterData }) {
    const resource = selectFooter(footer.template)
    if (!resource) return null
    const result = resource.read()
    if ('failed' in result) {
        return <p role="alert" data-mwt-footer-failed>Unable to load store footer. <button type="button" onClick={() => window.location.reload()}>Reload page</button></p>
    }
    const Template = result.value.default
    return <Template config={footer.config} logoCandidates={footer.logoCandidates} />
}

export default function StorefrontFooter({ footer }: Props) {
    if (!footer) {
        return null
    }

    return (
        <Suspense fallback={<p role="status" data-mwt-footer-pending>Loading store footer…</p>}>
            <SelectedFooter footer={footer} />
        </Suspense>
    )
}
