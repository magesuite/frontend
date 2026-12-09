<?php

declare(strict_types=1);

namespace MageSuite\Frontend\Plugin\ConfigurableProduct\Model\Product\Type\Configurable;

class ReturnOnlyInStockSalableUsedProducts
{
    public function __construct(
        protected \MageSuite\Frontend\Service\Product\Configurable\SalableVariantsProvider $salableVariantsProvider
    ) {
    }

    public function aroundGetSalableUsedProducts(
        \Magento\ConfigurableProduct\Model\Product\Type\Configurable $subject,
        callable $proceed,
        \Magento\Catalog\Model\Product $product,
        ?array $requiredAttributeIds = null
    ): array {
        return $this->salableVariantsProvider->getSalableVariants($product, $requiredAttributeIds);
    }
}
