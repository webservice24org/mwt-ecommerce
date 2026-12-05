<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Media tests must explicitly opt in to each mode, regardless of local .env.
        config([
            'image-derivatives.storefront_delivery_enabled' => false,
            'image-derivatives.queue_enabled' => false,
            'image-derivatives.classic_page_upload_enabled' => false,
            'image-derivatives.product_description_upload_enabled' => false,
            'image-derivatives.section_upload_enabled' => false,
            'image-derivatives.hero_upload_enabled' => false,
            'image-derivatives.banner_upload_enabled' => false,
            'image-derivatives.branding_upload_enabled' => false,
            'image-derivatives.catalog_upload_enabled' => false,
            'image-derivatives.product_upload_enabled' => false,
        ]);
    }
}
