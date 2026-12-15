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

    public function testItKeepsTheMeaningOfAlreadyEncodedEntities(): void
    {
        $metadata = $this->renderMetadataWithTags(['og:description' => 'Women&apos;s boots &quot;QuickPlus&quot; &amp; Zubehör&nbsp;&hellip; &amp;copy; &amp;lt;b&amp;gt;']);

        $this->assertMatchesRegularExpression('/<meta property="og:description" content="([^"]*)"\/>/', $metadata);
        preg_match('/<meta property="og:description" content="([^"]*)"\/>/', $metadata, $matches);
        $this->assertSame("Women's boots \"QuickPlus\" & Zubehör\u{00A0}… &copy; &lt;b&gt;", html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    protected function renderMetadataWithTags(array $tags): string
    {
        $tagsCollector = $this->createMock(\MageSuite\Opengraph\Service\TagsCollector::class);
        $tagsCollector->method('getTags')->willReturn($tags);
        $this->objectManager->addSharedInstance($tagsCollector, \MageSuite\Opengraph\Service\TagsCollector::class);

        return $this->objectManager->create(\Magento\Framework\View\Page\Config\Renderer::class)->renderMetadata();
    }
}
