<?php

return [
    // Separate delivery opt-in; never enables generation or public storage access.
    'storefront_delivery_enabled' => (bool) env('MWT_STOREFRONT_IMAGE_DERIVATIVES', false),

    // Explicit queue transport opt-in. Existing module switches still control upload hooks.
    'queue_enabled' => (bool) env('MWT_IMAGE_DERIVATIVE_QUEUE', false),

    // Saved, finalized editor images only. Private synchronous staging is opt-in.
    'classic_page_upload_enabled' => (bool) env('MWT_CLASSIC_PAGE_IMAGE_DERIVATIVES', false),

    'product_description_upload_enabled' => (bool) env('MWT_PRODUCT_DESCRIPTION_IMAGE_DERIVATIVES', false),

    // Private staging of saved Content, CTA, Features and Testimonials sections.
    'section_upload_enabled' => (bool) env('MWT_SECTION_IMAGE_DERIVATIVES', false),

    // Private staging of saved Hero sections only; disabled until queue integration.
    'hero_upload_enabled' => (bool) env('MWT_HERO_IMAGE_DERIVATIVES', false),

    // Private staging of saved promotional banners only.
    'banner_upload_enabled' => (bool) env('MWT_BANNER_IMAGE_DERIVATIVES', false),

    // Opt in only after migration and local GD/quality acceptance.
    // Private staging of saved global branding only.
    'branding_upload_enabled' => (bool) env('MWT_BRANDING_IMAGE_DERIVATIVES', false),

    // Separate opt-in for category and brand images; private staging only.
    'catalog_upload_enabled' => (bool) env('MWT_CATALOG_IMAGE_DERIVATIVES', false),

    'product_upload_enabled' => (bool) env('MWT_PRODUCT_IMAGE_DERIVATIVES', false),
];
