import './bootstrap'

import { createRouteToastLoader } from '@/lib/routeToastLoader'
import { createInertiaApp } from '@inertiajs/react'
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers'
import { type ComponentType, useSyncExternalStore } from 'react'
import { createRoot } from 'react-dom/client'

type PageModule = { default: ComponentType; prepareInitialStorefrontPage?: (props: unknown) => Promise<void> }
let firstResolution = true
const pageModules = import.meta.glob<PageModule>(["./Pages/**/*.tsx","!./Pages/Admin/PageBuilder/Media/PageBuilderImageField.tsx","!./Pages/Admin/PageBuilder/Pages/Partials/AddSectionDialog.tsx","!./Pages/Admin/PageBuilder/Pages/Partials/EditSectionDialog.tsx","!./Pages/Admin/PageBuilder/Pages/Partials/PageForm.tsx","!./Pages/Admin/PageBuilder/Pages/Partials/SectionLibraryCard.tsx","!./Pages/Admin/PageBuilder/Pages/Partials/SectionLibraryDialog.tsx","!./Pages/Admin/PageBuilder/Sections/Editors/BrandEditor.tsx","!./Pages/Admin/PageBuilder/Sections/Editors/BrandSourceField.tsx","!./Pages/Admin/PageBuilder/Sections/Editors/CallToActionEditor.tsx","!./Pages/Admin/PageBuilder/Sections/Editors/ContentEditor.tsx","!./Pages/Admin/PageBuilder/Sections/Editors/FaqEditor.tsx","!./Pages/Admin/PageBuilder/Sections/Editors/FaqItemsEditor.tsx","!./Pages/Admin/PageBuilder/Sections/Editors/FeaturedProductsEditor.tsx","!./Pages/Admin/PageBuilder/Sections/Editors/FeaturesBenefitsEditor.tsx","!./Pages/Admin/PageBuilder/Sections/Editors/HeroContentSlideEditor.tsx","!./Pages/Admin/PageBuilder/Sections/Editors/HeroEditor.tsx","!./Pages/Admin/PageBuilder/Sections/Editors/HeroImageSlideEditor.tsx","!./Pages/Admin/PageBuilder/Sections/Editors/HeroSlideManager.tsx","!./Pages/Admin/PageBuilder/Sections/Editors/ProductCategoriesEditor.tsx","!./Pages/Admin/PageBuilder/Sections/Editors/ProductCollectionEditor.tsx","!./Pages/Admin/PageBuilder/Sections/Editors/PromotionalBannerEditor.tsx","!./Pages/Admin/PageBuilder/Sections/Editors/SectionEditorRenderer.tsx","!./Pages/Admin/PageBuilder/Sections/Editors/SpacerDividerEditor.tsx","!./Pages/Admin/PageBuilder/Sections/Editors/TestimonialItemsEditor.tsx","!./Pages/Admin/PageBuilder/Sections/Editors/TestimonialsEditor.tsx","!./Pages/Admin/PageBuilder/Sections/Editors/UnsupportedSectionEditor.tsx","!./Pages/Admin/PageBuilder/Sections/Previews/FeaturedProductsPreview.tsx","!./Pages/Admin/PageBuilder/Sections/Previews/GenericSectionPreview.tsx","!./Pages/Admin/PageBuilder/Sections/Previews/SectionPreviewRenderer.tsx","!./Pages/Admin/PageBuilder/Sections/UnsupportedSectionEditor.tsx","!./Pages/Admin/PromoCodes/PromoCodeForm.tsx","!./Pages/Admin/Promotions/PromotionForm.tsx","!./Pages/Profile/Partials/DeleteUserForm.tsx","!./Pages/Profile/Partials/UpdateAvatarForm.tsx","!./Pages/Profile/Partials/UpdatePasswordForm.tsx","!./Pages/Profile/Partials/UpdateProfileInformationForm.tsx"])

const appName = import.meta.env.VITE_APP_NAME || 'Laravel'

const routeToast = createRouteToastLoader(() => import('@/Components/ToastProvider'))

function RouteToastHost() {
    const Provider = useSyncExternalStore(routeToast.subscribe, routeToast.getSnapshot)

    return Provider ? <Provider /> : null
}

createInertiaApp({
    title: (title) => `${title} - ${appName}`,

    resolve: async (name) => {
        const initial = firstResolution
        firstResolution = false
        const raw = initial ? document.getElementById('app')?.getAttribute('data-page') : null
        const initialPage = raw ? JSON.parse(raw) as { component?: string; props?: unknown } : null
        const prepareFooter = initialPage?.component === name && name.startsWith('Frontend/')
            ? import('@/Components/Frontend/FooterBuilder/StorefrontFooter').then(module => module.prepareInitialStorefrontFooter(initialPage.props))
            : Promise.resolve()
        const [page] = await Promise.all([
            resolvePageComponent<PageModule>(`./Pages/${name}.tsx`, pageModules),
            routeToast.ensureForPage(name),
            prepareFooter,
        ])

        if (initial && page.prepareInitialStorefrontPage) {
            if (initialPage?.component === name) await page.prepareInitialStorefrontPage(initialPage.props)
        }

        return page.default
    },

    setup({ el, App, props }) {
        const root = createRoot(el)

        root.render(
            <>
                <App {...props} />
                <RouteToastHost />
            </>,
        )
    },

    progress: {
        color: '#4B5563',
    },
})
