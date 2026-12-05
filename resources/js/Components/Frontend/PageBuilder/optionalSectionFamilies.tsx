import { Suspense } from 'react'
import { createSectionFamilyResource } from './sectionFamilyResource'
import type { StorefrontSectionProps } from './types'

const testimonials = createSectionFamilyResource(() => import('./Sections/Testimonials/TestimonialsFamily'))
const faq = createSectionFamilyResource(() => import('./Sections/Faq/FaqFamily'))

function selectFamily(type: unknown, template: unknown) {
    if (type === 'testimonials' && (template === 'grid_slider' || template === 'spotlight_slider' || template === 'card_slider')) return testimonials
    if (type === 'faq' && (template === 'accordion' || template === 'two_column' || template === 'side_panel')) return faq
    return null
}

/** Called only for the first document; selected families are ready before React mounts. */
export async function prepareStorefrontSectionFamilies(sections: unknown): Promise<void> {
    if (!Array.isArray(sections)) return
    const selected = new Set<NonNullable<ReturnType<typeof selectFamily>>>()
    for (const section of sections) {
        if (section && typeof section === 'object') {
            const family = selectFamily(section.type, section.template)
            if (family) selected.add(family)
        }
    }
    await Promise.all(Array.from(selected, family => family.prepare()))
}

function OptionalSection({ section }: StorefrontSectionProps) {
    const family = selectFamily(section.type, section.template)
    if (!family) return null
    const result = family.read()
    if ('failed' in result) {
        return <p role="alert" data-mwt-section-failed={section.type}>Unable to load this section. <button type="button" onClick={() => window.location.reload()}>Reload page</button></p>
    }
    return result.value.render({ section })
}

export function renderOptionalSection(props: StorefrontSectionProps) {
    // Later Inertia navigation may introduce a family absent from the first page.
    // Only the optional section suspends; hero and its image context stay mounted.
    return <Suspense fallback={<p role="status" data-mwt-section-pending={props.section.type}>Loading section…</p>}><OptionalSection {...props} /></Suspense>
}
