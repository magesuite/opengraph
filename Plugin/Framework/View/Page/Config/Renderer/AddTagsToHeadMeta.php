<?php

declare(strict_types=1);

namespace MageSuite\Opengraph\Plugin\Framework\View\Page\Config\Renderer;

class AddTagsToHeadMeta
{
    public function __construct(
        protected \MageSuite\Opengraph\Helper\Configuration $configuration,
        protected \MageSuite\Opengraph\Helper\PageType $pageType,
        protected \MageSuite\Opengraph\Service\TagsCollector $tagsCollector,
        protected \Magento\Framework\Escaper $escaper
    ) {
    }

    public function afterRenderMetadata(\Magento\Framework\View\Page\Config\Renderer $subject, string $result): string
    {
        if (!$this->configuration->isEnabled()) {
            return $result;
        }

        $tags = $this->tagsCollector->getTags($this->pageType->getPageType());

        if (empty($tags)) {
            return $result;
        }

        foreach ($tags as $name => $value) {
            if (empty($value)) {
                continue;
            }

            $result .= $this->renderTag((string)$name, (string)$value);
        }

        return $result;
    }

    protected function renderTag(string $name, string $value): string
    {
        return sprintf('<meta property="%s" content="%s"/>%s', $this->escaper->escapeHtml($name), $this->escapeContent($value), "\n");
    }

    protected function escapeContent(string $value): string
    {
        return htmlspecialchars(strip_tags($value), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8', false); // phpcs:ignore Magento2.Functions.DiscouragedFunction
    }
}
