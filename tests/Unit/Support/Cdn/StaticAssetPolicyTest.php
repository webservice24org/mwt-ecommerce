<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Cdn;

use App\Support\Cdn\StaticAssetPolicy;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class StaticAssetPolicyTest extends TestCase
{
    private const MANIFEST = '{"entry":{"file":"assets/app-Abc12345.js","css":["assets/app-Xyz12345.css"],"assets":["assets/image-Abc12345.webp","assets/mutable.js"]}}';

    public function test_exact_manifest_assets_are_candidates(): void
    {
        $policy = new StaticAssetPolicy(true, self::MANIFEST);
        $this->assertSame(['/build/assets/app-Abc12345.js', '/build/assets/app-Xyz12345.css'], $policy->candidates());
        $this->assertTrue($policy->eligible('GET', '/build/assets/app-Abc12345.js'));
        $this->assertTrue($policy->eligible('HEAD', '/build/assets/app-Xyz12345.css'));
    }

    public function test_disabled_policy_denies_everything(): void
    {
        $this->assertFalse((new StaticAssetPolicy(false, self::MANIFEST))->eligible('GET', '/build/assets/app-Abc12345.js'));
    }

    public function test_untrusted_targets_and_methods_are_denied(): void
    {
        $policy = new StaticAssetPolicy(true, self::MANIFEST);
        foreach (['/', '/admin', '/account', '/cart', '/checkout', '/sitemap.xml', '/robots.txt', '/storage/private.jpg', '/media/derivatives/v1/product/1/card/test.webp', '/build/manifest.json', '/build/assets/unknown-Abc12345.js', '/build/assets/image-Abc12345.webp', '/build/assets/mutable.js', '/build/assets/app-Abc12345.js?x=1', '/build/assets/app-Abc12345.js?', '/build/assets/%61pp-Abc12345.js', '/build/assets/../assets/app-Abc12345.js', '//build/assets/app-Abc12345.js', 'https://example.test/build/assets/app-Abc12345.js', '/build/assets/app-Abc12345.js/'] as $target) {
            $this->assertFalse($policy->eligible('GET', $target), $target);
        }
        foreach (['POST', 'PUT', 'DELETE', 'OPTIONS', 'get'] as $method) {
            $this->assertFalse($policy->eligible($method, '/build/assets/app-Abc12345.js'));
        }
    }

    public function test_sensitive_request_headers_are_denied(): void
    {
        $policy = new StaticAssetPolicy(true, self::MANIFEST);
        $path = '/build/assets/app-Abc12345.js';
        $this->assertFalse($policy->eligible('GET', $path, true));
        $this->assertFalse($policy->eligible('GET', $path, false, true));
        $this->assertFalse($policy->eligible('GET', $path, false, false, true));
    }

    public function test_invalid_manifest_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new StaticAssetPolicy(true, '{"entry":{"file":123}}');
    }
}
