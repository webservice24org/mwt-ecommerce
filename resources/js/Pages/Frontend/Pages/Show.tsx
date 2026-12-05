import { prepareStorefrontSectionFamilies } from '@/Components/Frontend/PageBuilder/optionalSectionFamilies'

import StorefrontPageLayout from '@/Components/Frontend/PageBuilder/StorefrontPageLayout'
import StorefrontSectionRenderer from '@/Components/Frontend/PageBuilder/StorefrontSectionRenderer'
import StorefrontBreadcrumbs from '@/Components/Frontend/Navigation/StorefrontBreadcrumbs'
import StorefrontSeo from '@/Components/Frontend/Seo/StorefrontSeo'
import FrontendLayout from '@/Layouts/Frontend/FrontendLayout'

import type {
    ResolvedSeo,
} from '@/types/seo'

import type {
    StructuredDataDocument,
} from '@/types/structured-data'

import type {
    StorefrontBreadcrumbItem,
} from '@/types/storefront'

import type {
    StorefrontPage,
} from '@/types/storefront-page'

import type { BuilderImageMap } from '@/Components/Frontend/PageBuilder/Shared/builder-image-candidates'

interface Props {
    page: StorefrontPage
    builderImageCandidates?: BuilderImageMap
    seo: ResolvedSeo
    breadcrumbStructuredData:
        | StructuredDataDocument
        | null
}

interface BuilderPageProps {
    page: StorefrontPage
    imageCandidates?: BuilderImageMap
}

export function prepareInitialStorefrontPage(props: unknown): Promise<void> {
    const page = (props as { page?: { sections?: unknown } } | null)?.page
    return prepareStorefrontSectionFamilies(page?.sections)
}

export default function Show({
    page,
    seo,
    breadcrumbStructuredData,
    builderImageCandidates,
}: Props) {
    const breadcrumbs:
        StorefrontBreadcrumbItem[] = [
            {
                label:
                    'Home',

                href:
                    '/',
            },

            {
                label:
                    page.title,
            },
        ]

    return (
        <FrontendLayout>
            {/*
             * SEO values are now resolved by Laravel.
             *
             * React no longer determines:
             * - title fallback
             * - description fallback
             * - social-image fallback
             */}
            <StorefrontSeo
                seo={seo}
                jsonLd={
                    breadcrumbStructuredData
                }
            />

            <main className="w-full min-w-0">
                {page.show_breadcrumbs && (
                    <div className="mx-auto w-full max-w-7xl px-4 pt-8 sm:px-6 lg:px-8">
                        <StorefrontBreadcrumbs
                            items={
                                breadcrumbs
                            }
                        />
                    </div>
                )}

                <StorefrontPageLayout
                    layout={
                        page.layout
                    }
                >
                    <BuilderPage
                        imageCandidates={builderImageCandidates}
                        page={page}
                    />
                </StorefrontPageLayout>
            </main>
        </FrontendLayout>
    )
}

function BuilderPage({
    page,
    imageCandidates,
}: BuilderPageProps) {
    if (
        page.sections.length ===
        0
    ) {
        return (
            <div className="mx-auto w-full max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
                <div className="rounded-xl border border-dashed border-neutral-300 p-8 text-center text-sm text-neutral-500">
                    This page does not
                    contain any visible
                    sections yet.
                </div>
            </div>
        )
    }

    return (
        <div className="w-full min-w-0">
            {page.sections.map(
                (
                    section,
                    index,
                ) => (
                    <StorefrontSectionRenderer
                        key={
                            section.id
                        }
                        section={
                            section
                        }
                        imageCandidates={imageCandidates?.[section.id]}
                        criticalHero={index === 0 && section.type === 'hero'}
                    />
                ),
            )}
        </div>
    )
}
