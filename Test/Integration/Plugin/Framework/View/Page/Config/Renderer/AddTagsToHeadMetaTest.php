<?php

declare(strict_types=1);

namespace MageSuite\Opengraph\Test\Integration\Plugin\Framework\View\Page\Config\Renderer;

#[\Magento\TestFramework\Fixture\AppArea('frontend')]
#[\Magento\TestFramework\Fixture\AppIsolation(true)]
class AddTagsToHeadMetaTest extends \PHPUnit\Framework\TestCase
{
    protected ?\Magento\TestFramework\ObjectManager $objectManager = null;

    protected function setUp(): void
    {
        $this->objectManager = \Magento\TestFramework\Helper\Bootstrap::getObjectManager();
    }

    public function testItEscapesDoubleQuotesInTagContent(): void
    {
        $metadata = $this->renderMetadataWithTags(['og:title' => 'Metabo Säbelsägeblatt "fast wood" | Max Urech AG']);

        $this->assertStringContainsString('<meta property="og:title" content="Metabo Säbelsägeblatt &quot;fast wood&quot; | Max Urech AG"/>', $metadata);
    }

    public function testItLeavesEntityReferencesUntouched(): void
    {
        $description = 'Women&apos;s boots &quot;QuickPlus&quot; &amp; Zubehör&nbsp;&hellip; &amp;copy; &amp;lt;b&amp;gt; Made in Germany &copy 2026 &#169 >> a & b';
        $metadata = $this->renderMetadataWithTags(['og:description' => $description]);

        $this->assertStringContainsString(sprintf('<meta property="og:description" content="%s"/>', $description), $metadata);
    }

    protected function renderMetadataWithTags(array $tags): string
    {
        $tagsCollector = $this->createMock(\MageSuite\Opengraph\Service\TagsCollector::class);
        $tagsCollector->method('getTags')->willReturn($tags);
        $this->objectManager->addSharedInstance($tagsCollector, \MageSuite\Opengraph\Service\TagsCollector::class);

        return $this->objectManager->create(\Magento\Framework\View\Page\Config\Renderer::class)->renderMetadata();
    }
}
