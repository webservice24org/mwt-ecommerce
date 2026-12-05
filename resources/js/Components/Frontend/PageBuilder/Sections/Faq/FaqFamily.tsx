import FaqAccordionSection from '@/Components/Frontend/PageBuilder/Sections/Faq/FaqAccordionSection'
import FaqTwoColumnSection from '@/Components/Frontend/PageBuilder/Sections/Faq/FaqTwoColumnSection'
import FaqSidePanelSection from '@/Components/Frontend/PageBuilder/Sections/Faq/FaqSidePanelSection'

import type { StorefrontSectionProps, StorefrontSectionRender } from '@/Components/Frontend/PageBuilder/types'

function renderFaqAccordion({ section }: StorefrontSectionProps) {
    return <FaqAccordionSection section={section} />
}

function renderFaqTwoColumn({ section }: StorefrontSectionProps) {
    return <FaqTwoColumnSection section={section} />
}

function renderFaqSidePanel({ section }: StorefrontSectionProps) {
    return <FaqSidePanelSection section={section} />
}

const renderers: Record<string, StorefrontSectionRender> = {
    accordion: renderFaqAccordion,
    two_column: renderFaqTwoColumn,
    side_panel: renderFaqSidePanel,
}

export function render(props: StorefrontSectionProps) {
    return renderers[props.section.template]?.(props) ?? null
}
