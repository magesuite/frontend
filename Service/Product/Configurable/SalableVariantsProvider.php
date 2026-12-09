<?php

declare(strict_types=1);

namespace MageSuite\Frontend\Service\Product\Configurable;

class SalableVariantsProvider
{
    protected const string SALABLE_VARIANTS_DATA_KEY = '_cache_instance_used_salable_products';

    public function __construct(
        protected \MageSuite\Frontend\Helper\Product\Stock $stockHelper
    ) {
    }

    public function getSalableVariants(\Magento\Catalog\Model\Product $product, ?array $requiredAttributeIds = null): array
    {
        if (!$product->hasData(self::SALABLE_VARIANTS_DATA_KEY)) {
            $product->setData(self::SALABLE_VARIANTS_DATA_KEY, $this->getInStockSalableVariants($product, $requiredAttributeIds));
        }

        return $product->getData(self::SALABLE_VARIANTS_DATA_KEY);
    }

    protected function getInStockSalableVariants(\Magento\Catalog\Model\Product $product, ?array $requiredAttributeIds): array
    {
        $variants = $product->getTypeInstance()->getUsedProducts($product, $requiredAttributeIds);
        $variantsIds = array_map(fn (\Magento\Catalog\Model\Product $variant) => $variant->getId(), $variants);
        $stockStatuses = $this->stockHelper->getStockStatuses($variantsIds);

        return array_filter($variants, fn (\Magento\Catalog\Model\Product $variant) => $this->isVariantSalable($variant, $stockStatuses));
    }

    protected function isVariantSalable(\Magento\Catalog\Model\Product $variant, array $stockStatuses): bool
    {
        $stockStatus = $stockStatuses[$variant->getId()];

        return (int)$stockStatus->getStockStatus() === \Magento\CatalogInventory\Model\Stock\Status::STATUS_IN_STOCK && $variant->isSalable();
    }
}
