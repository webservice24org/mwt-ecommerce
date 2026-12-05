import { memo, useMemo } from 'react'
import StorefrontSectionLayout from '@/Components/Frontend/PageBuilder/StorefrontSectionLayout'
import { renderStorefrontSection } from '@/Components/Frontend/PageBuilder/storefrontSectionRegistry'
import { BuilderImageContext } from './Shared/BuilderResponsiveImage'
import type { BuilderSectionImageMap } from './Shared/builder-image-candidates'
import type { StorefrontResolvedSection } from '@/types/storefront-page'

interface Props {
    section: StorefrontResolvedSection
    imageCandidates?: BuilderSectionImageMap
    criticalHero?: boolean
}

function StorefrontSectionRenderer({ section, imageCandidates, criticalHero = false }: Props) {
    const context = useMemo(() => ({
        owner: section.id,
        sources: imageCandidates,
        criticalHero: criticalHero && section.type === 'hero',
    }), [section.id, section.type, imageCandidates, criticalHero])

    const content = renderStorefrontSection({
        section,
    })

    if (content === null) {
        return null
    }

    return (
        <BuilderImageContext.Provider value={context}>
            <StorefrontSectionLayout layout={section.layout}>{content}</StorefrontSectionLayout>
        </BuilderImageContext.Provider>
    )
}

export default memo(StorefrontSectionRenderer)
