import TestimonialGridSliderSection from '@/Components/Frontend/PageBuilder/Sections/Testimonials/TestimonialGridSliderSection'
import TestimonialSpotlightSliderSection from '@/Components/Frontend/PageBuilder/Sections/Testimonials/TestimonialSpotlightSliderSection'
import TestimonialCardSliderSection from '@/Components/Frontend/PageBuilder/Sections/Testimonials/TestimonialCardSliderSection'

import type { StorefrontSectionProps, StorefrontSectionRender } from '@/Components/Frontend/PageBuilder/types'

function renderTestimonialGridSlider({ section }: StorefrontSectionProps) {
    return <TestimonialGridSliderSection section={section} />
}

function renderTestimonialSpotlightSlider({ section }: StorefrontSectionProps) {
    return <TestimonialSpotlightSliderSection section={section} />
}

function renderTestimonialCardSlider({ section }: StorefrontSectionProps) {
    return <TestimonialCardSliderSection section={section} />
}

const renderers: Record<string, StorefrontSectionRender> = {
    grid_slider: renderTestimonialGridSlider,
    spotlight_slider: renderTestimonialSpotlightSlider,
    card_slider: renderTestimonialCardSlider,
}

export function render(props: StorefrontSectionProps) {
    return renderers[props.section.template]?.(props) ?? null
}
