# MageSuite_Frontend

## Overview

- Module: `MageSuite_Frontend`
- Namespace: `MageSuite\Frontend`
- Package: `creativestyle/magesuite-frontend`
- GitLab repo: `magesuite/frontend`
- Project: reusable MageSuite module (base package of the MageSuite storefront, used by theme-creativeshop and many `magesuite-*` packages)
- Depends on (only `Magento_Catalog`, `Magento_Sales`, `Magento_Review` are sequenced; `composer.json` requires only `creativestyle/magesuite-discount`):
  - `MageSuite_Discount`: `Helper/Product.php` delegates the deprecated sale methods
  - `MageSuite_ContentConstructorFrontend`: `UrlResolver` for category custom URLs, `Helper\Category` product counts in the tree, `ProductCarouselDataProvider` for featured products
  - `MageSuite_ContentConstructorAdmin`: `Helper/CcConfig.php` only
  - `MageSuite_Media`: thumbnail generator for WYSIWYG and category teaser images
  - `MageSuite_Opengraph`: category image teaser tag provider
  - `MageSuite_ProductTile`: simplified bundle plugin target
  - `Magento_OrderCancellationUi`: view model used by `order/info/buttons.phtml`
  - `Smile_ElasticsuiteCatalog`: empty subclass `Model/ResourceModel/Product/Fulltext/Collection.php`
- Admin config: no own section; adds fields to core sections `catalog/frontend`, `google/optimize`, `sales/general` and section `seo` under the MageSuite tab
- ACL: `MageSuite_Frontend::config_frontend` (declared, not referenced by `system.xml` or any controller)
- Config reader: none central; `Helper/Category.php`, `Helper/Category/View.php`, `Helper/Order.php`, `Helper/Optimize.php`, `Helper/Configuration.php` (assets timestamp, read uncached from DB)

## Summary

Base storefront package of MageSuite that bundles many unrelated frontend and admin tweaks: category custom URLs (redirects, links, breadcrumbs, sitemap exclusion), per-category grid/list default view, full-path product breadcrumbs, simplified bundle products, CMS page groups for language switching, and the shared category tree and review summary helpers used by content constructor, navigation and the theme. It also patches core behaviour around assets (JS/CSS URL timestamp, retrying asset reads, no merged-file cleanup), WYSIWYG media (SVG/WebP/WebM uploads, thumbnails, PNG transparency, a font-size toolbar button), widget parameter base64 encoding, configurable option sorting, swatches with value `0`, the `magento_version` endpoint (404) and Cloudflare client IP detection.

## Features

### 1. Category custom URL (IPET-1384, HAAR-5444)

- Why: a category can point to another URL; breadcrumbs and menus must link straight to it, without redirect chains (HAAR-5444)
- Entry:
  - `Plugin/Catalog/Model/Category/SetCategoryCustomUrl.php`, after `Category::getUrl()`, frontend
  - `Plugin/UrlRewrite/Model/Storage/AbstractStorage/SetCategoryCustomUrl.php`, after `findOneByData()`, frontend; turns the category rewrite into a redirect to the custom URL
  - `Plugin/Catalog/Model/ResourceModel/Category/AddCustomUrlToChildrenCollection.php` (after `getChildrenCategories`) and `AddCustomUrlToParentCategoriesCollection.php` (around `getParentCategories`, never calls `$proceed`), frontend, sortOrder 10
  - `Plugin/Sitemap/Model/ItemProvider/Category/RemoveCategoryWithCustomCategoryUrl.php`, after `getItems()`, global, sortOrder 2; query in `Model/ResourceModel/Category/Collection.php`
- Config: `seo/category/custom_url_redirection_type`, default `302` (global scope only)
- DB: category EAV attribute `category_custom_url` (varchar, store scope, `Setup/UpgradeData.php`)
- Logic:
  - `Helper/Category::prepareCategoryCustomUrl()`: values containing `http` are used as is with trailing `/` trimmed; others are prefixed with the store base URL
  - `getUrl()` resolves CC directives through `ContentConstructorFrontend\Service\UrlResolver`; on error it logs and keeps the normal URL
  - an absolute custom URL turns the rewrite into entity type `custom`, entity id `0`
- Gotchas:
  - `AddCustomUrlToParentCategoriesCollection` copies core `getParentCategories()` and only adds the attribute; re-check it after Magento upgrades
  - the sitemap query inner-joins the store-0 value, so a custom URL set only on a store view does not remove the category from the sitemap
  - `Model/Category/Tree.php` also selects `category_custom_url`, so menus built from it use the custom URL

### 2. Category default view mode and sort direction

- Entry:
  - `Plugin/CategoryView.php` (after `ListProduct::getMode`) and `Plugin/CategoryViewSwitcher.php` (after `ProductList::getDefaultViewMode`), global
  - `Controller/Adminhtml/Category/Save.php`, preference for core category save, adds `category_view` to `use_config` inputs
  - `view/adminhtml/ui_component/category_form.xml` and `catalogstaging_category_update_form.xml`
  - `view/frontend/layout/catalog_category_view.xml` sets the toolbar default direction from `Helper/Category/View::getSortDirection()`
- Config: `catalog/frontend/sort_direction` (no default in `config.xml`; source `Model/Config/Source/SortingDestination.php`)
- DB: category EAV attribute `category_view` (`grid-list` / `list-grid`, source `Model/Category/Attribute/Source/CategoryDisplay.php`)
- Logic:
  - the first part of the value (`grid` / `list`) becomes the mode; `product_list_mode` in the request wins only in `CategoryView`

### 3. Product breadcrumbs with full category path

- Entry: `Observer/Catalog/Product/FullPathBreadcrumbs.php` on `catalog_controller_product_init_after` (frontend); `Plugin/ReAddBreadcrumbsToProductView.php` (after `Product\View::setLayout`, creates `Magento\Catalog\Block\Breadcrumbs`); `view/frontend/layout/catalog_product_view.xml` sets the server-side breadcrumbs template
- Logic:
  - `Service/Breadcrumb/FirstCategoryFinder.php` (preference for `BreadcrumbCategoryFinderInterface`) picks the product category with the lowest `entity_id` below the store root (`Model/ResourceModel/Category/FirstCategoryFinder.php`), memoised per product and store (MGS-5765)
  - the found category always replaces `current_category`, even when the visitor came from another category
- Gotchas:
  - swap the strategy through the `BreadcrumbCategoryFinderInterface` preference; theme-creativeshop's `ProductCategory` block (`Block/Product/View/ProductCategory.php`) shows the same `current_category`

### 4. Simplified bundle products

- Why: a bundle without choices is sold like a simple product, from listings and the PDP
- DB: product EAV attribute `is_simplified_bundle` (global, bundle only, `used_in_product_listing`)
- Entry:
  - `Observer/AddLayoutUpdateForSimplifiedBundle.php` on `layout_load_before` (frontend): adds handles `catalog_product_view_type_simplified_bundle`, `checkout_cart_configure_type_simplified_bundle`, `wishlist_index_configure_type_simplified_bundle` (MGS-4770); the handles themselves live in the theme
  - `Plugin/Catalog/Model/Product/Type/AbstractType/AllowBuyingSimplifiedBundleFromList.php`, `Plugin/Catalog/Block/Product/ListProduct/AddBundleSelectionsToSimplifiedBundle.php` (adds all selections as `bundle_option` to the add-to-cart post params), `Plugin/Bundle/Pricing/Render/FinalPriceBox/HideRangePriceInSimplifiedBundle.php`, `Plugin/ProductTile/Helper/AddToCart/MarkSimplifiedBundleAsNotConfigurable.php`; all global, no sortOrder
  - `Form/Modifier/CreativeshopIcon.php` (adminhtml product form modifier) adds the MageSuite icon class to the attribute

### 5. CMS page groups across store views

- Why: the store switcher on a CMS page leads to the matching page of the target store view
- DB: `cms_page.page_group_identifier` (`db_schema.xml`); admin field and listing column in `view/adminhtml/ui_component/cms_page_form.xml` / `cms_page_listing.xml`
- Entry: `Plugin/SwitchStoreViewReplaceUrl.php` (after `Store\Block\Switcher::getTargetStorePostData`, only on `cms_page_view`), `Plugin/Cms/Block/Widget/Page/Link/GetPageUrlByGroupIdentifier.php` (widget param `page-group-id` when no `href`), `Service/Store/UrlGenerator.php`
- Gotchas:
  - also read by `magesuite-seo-hreflang` (`Model/Entity/CmsPage.php`)

### 6. Category tree and category node cache

- Entry: `Model/Category/Tree.php`, `Helper/Category::getCategoryNode()`; used by `magesuite-content-constructor-frontend` (navigation, category links, button), `magesuite-navigation`, theme-creativeshop `category-tree.phtml`
- Logic:
  - tree cached 1 day per `only_included_in_menu` / root / store, tags `cat_c` + `categories_tree`; node cached 1 day under `layered_navigation_tree_*`, tags `cat_c` + `layered_navigation_tree`
  - a requested category missing from the cached tree triggers a rebuild (HAAR-3821)
  - product counts come from `ContentConstructorFrontend\Helper\Category::getNumberOfProducts()`
- Gotchas:
  - `Tree` stores the cache with the native PHP serializer (`Serializer\Serialize`), `Helper/Category` with `SerializerInterface` (JSON)

### 7. Review summary helper (IPET-1922)

- Entry: `Helper/Review.php` (reached through `Helper/Product::getReviewSummary()`), `Model/ReviewRepository.php`, `Model/ReviewVoteRepository.php`
- DB: index `RATING_OPTION_VOTE_ENTITY_PK_VALUE` on `rating_option_vote.entity_pk_value` (vote lookup cost)
- Logic:
  - returns `maxStars` (5), `activeStars` (summary / 20, 2 decimals), `count`, and with `$includeVotes` per-star vote counts of approved reviews and per-rating averages
- Gotchas:
  - `magesuite-review` plugs into `getReviewSummary()` and uses both repositories; `magesuite-product-tile` and the theme call `Helper/Product`

### 8. JS/CSS asset URL timestamp and asset robustness

- Entry:
  - `Plugin/Framework/View/Asset/File/AppendTimestampToAssetUrl.php`, after `File::getUrl`, frontend: appends `?t=<timestamp>` to JS/CSS URLs
  - `Controller/Adminhtml/Assets/RefreshUrlTimestamp.php` (`frontend_extension/assets/refreshUrlTimestamp`), button in `view/adminhtml/layout/adminhtml_cache_index.xml` (Cache Management)
  - `Plugin/Framework/View/Asset/File/RetryAssetLoadingOnError.php`, around `File::getContent`, frontend: up to 9 attempts 50 ms apart on empty content or errors, then returns `''`
  - `Plugin/DisableCleanMergedJsCss.php` (merged JS/CSS are never cleaned), `Plugin/DisableCustomViewConfigPath.php` (no theme `view.xml` customization from media), global
- Config: `web/assets/url_timestamp` (no default; written by the controller)
- Gotchas:
  - `Helper/Configuration` reads the timestamp from `core_config_data` directly (bypasses config cache), once per request; the admin text still asks to clear caches because of FPC and block caches

### 9. WYSIWYG media and widgets

- Entry:
  - SVG allowed in WYSIWYG storage and category image uploads (`etc/di.xml` arguments and `Magento\Catalog\CategoryImageUpload` virtual type); `Setup/Patch/Data/SetFileProtectedExtensions.php` removes `svg` from the protected file extensions
  - `Plugin/Magento/Cms/Model/Wysiwyg/Images/Storage/AllowUploadingAdditionalFileTypes.php`: no thumbnails/resize for `svg`, `webp`, `webm`
  - `Plugin/ResizeWysiwygImage.php` (before `resizeFile`) and `Plugin/ResizeCategoryImageTeaser.php` (around `Image` backend `afterSave`, attribute `image_teaser`) generate responsive thumbnails through `MageSuite\Media\Service\Thumbnail\Generator`
  - `Plugin/PreserveTransparencyOnModal.php`, after `Cms\Controller\Adminhtml\Wysiwyg\Directive::execute`: re-renders PNG previews with alpha
  - `view/adminhtml/requirejs-config.js`: mixin on `tinymceAdapter` adds a "Font Size" toolbar select applying `.h1`–`.h6` classes (CAP-167)
  - `EncodeWidgetContent` (adminhtml, before `Widget\Instance::save`), `DecodeWidgetOptions` (adminhtml) and `DecodeWidgetContent` (frontend, before `BlockInterface::toHtml`) base64-encode the widget params listed in `Model/Config/EncodedWidgetParamsConfig.php` `paramsToEncode`
- Gotchas:
  - the encoded param list is empty here; `magesuite-widget-salebar` fills it through `di.xml`
  - decoding is guessed by `isBase64Encoded()`, so a plain value that happens to be valid base64 is decoded too

### 10. Core overrides (preferences)

- `Model/Product/Image.php` for `Catalog\Model\Product\Image`: skips the memory check, caches `getimagesize()` per file in the default cache (native `serialize`, no tag, no TTL)
- `Model/Product/Type/Configurable.php` for the configurable type: `getSalableUsedProducts()` filters by stock status in one query (`Helper/Product/Stock.php`) and memoises in a static array per product id, ignoring `$requiredAttributeIds`; `hasCacheData()` is no longer called by core
- `Model/CategoryUrlRewriteGenerator.php`: for new categories in multistore keeps the default `url_key` / `url_path` per store (core bug workaround)
- `Pricing/Price/MinimalFinalPriceCalculator.php` for `MinimalPriceCalculatorInterface`: "as low as" uses the final price's minimal price
- `Controller/Adminhtml/Category/Save.php`, see feature 2
- Gotchas:
  - a static cache in `Configurable` survives the whole process (cron, consumers, integration tests)

### 11. Other storefront behaviour

- `Plugin/SortAttributeOptions.php` (around configurable `getAttributeOptions`, no sortOrder): sorts options by `eav_attribute_option.sort_order` (KRG-2688)
- `Plugin/Swatches/MissingZeroValueSwatch.php` (around `Swatches\Helper\Data::getSwatchesByOptionsId`): copy of core that keeps text swatches with value `0`
- `Plugin/UpdateHtmlLangAttribute.php`: `<html lang>` cut to 2 letters
- `Plugin/AddGoogleOptimizeContainerIdToJs.php`: `optimizeContainerId` from `google/optimize/optimize_container_id` into GA page tracking data
- `Plugin/Catalog/Block/Product/View/GalleryOptions/AddMaxheightToFotoramaOptionsJson.php`: `gallery/maxheight` view var into Fotorama options
- `Plugin/ProductAlert/AddInformationMessageBeforeLogin.php` (before `ProductAlert\Controller\Add::dispatch`, sortOrder 5): login notice for guests
- `Plugin/Block/Model/Block/AddIdToCacheKeys.php`: adds `cms_b_<block_id>` to CMS block cache tags
- `Plugin/Magento/Version/Controller/Index/Index/RedirectMagentoVersion.php`: `/magento_version` answers 404
- `Observer/LayoutHandleUpdateSupport.php` (`layout_load_before`): `<update handle>` inside layout update XML adds the handle (magento/magento2#5901)
- `Observer/AddFilterClassToBody.php` (`controller_front_send_response_before`): adds `page-with-active-filter` next to `page-with-filter` in the HTML when filters are active
- `etc/di.xml` `RemoteAddress` `alternativeHeaders`: `HTTP_CF_CONNECTING_IP`, then `HTTP_X_FORWARDED_FOR` (SCAFA-1565, external API calls through Cloudflare were mis-identified)
- `etc/di.xml` `CurrentCustomer` gets `App\View\Proxy` (ZJ-753, prevents an early layout build); `Block/Product/View/Tile` gets a customer session proxy (MGS-5791)
- `etc/fieldset.xml`: `order_address` company, street, city, region, postcode, country, telephone get the `to_customer` aspect
- `Setup/ConfigOptionsList.php`: `setup:install --static-on-demand-production=1` writes `static_content_on_demand_in_production` to `env.php` (needed for integration tests in production mode)

### 12. Order view buttons (MGS-5573)

- Entry: `view/frontend/templates/order/info/buttons.phtml`, set on `sales.order.info.buttons` in `sales_order_view.xml`, `sales_order_shipment.xml`, `sales_order_creditmemo.xml`
- Config: `sales/general/show_print_button`, default `1`
- Logic:
  - hides "Print Order" when disabled; keeps reorder and the `Magento_OrderCancellationUi` cancel button and modal
- Gotchas:
  - the template is a copy of core (aligned 07/2025); re-align after Magento upgrades

### 13. Cache warmup page

- Entry: `Controller/Cache/Warmup.php` (`frontend/cache/warmup`), layout `view/frontend/layout/frontend_cache_warmup.xml`: an uncached search-result page with `Block/Product/ProductList/Toolbar.php` (limit 100, expanded)
- Gotchas:
  - `magesuite-pagination` lists `frontend_cache_warmup` in its default action paths; what requests this page is unclear

## Dead code

No caller found in `vendor/creativestyle` or `app/code` (PHP, XML, PHTML, JS) and not registered:

- `Plugin/ReturnOnlyOneIpAddress.php`: never registered in any `di.xml` (core `RemoteAddress::filterAddress()` already takes one IP); only its unit test uses it
- `Block/Product/View/Tile.php` and `view/frontend/templates/product/tile.phtml`: the template needs `MageSuite\Frontend\Block\Twig`, which does not exist; the `customerSession` proxy in `etc/frontend/di.xml` still targets the block
- `Block/Graph/OpenGraph.php`, `Block/Product/View/Price.php`, `Helper/CcConfig.php`, `Helper/Page.php` (duplicate of `Service/Store/UrlGenerator`), `Helper/Product/Salability.php`, `ViewModel/FormatPrice.php`, `Service/AssetLocator.php` + `Service/MagentoAssetLocator.php` (preference only), `Model/ResourceModel/Product/Fulltext/Collection.php` (empty subclass)
- `Helper/Category::getFeaturedProducts()` / `getImageTeaser()`: no caller outside tests found
- `Plugin/UpdateCategoryImagesData.php`: returns early on Magento ≥ 2.3, so it never changes anything
- `view/adminhtml/web/catalog/category/assign-featured-products.js`: the template that loads it is in `magesuite-navigation`, which uses its own copy

## Known inaccuracies

- `etc/module.xml` sequences only `Magento_Catalog`, `Magento_Sales`, `Magento_Review`; classes from `MageSuite_ContentConstructorFrontend`, `MageSuite_ContentConstructorAdmin`, `MageSuite_Media`, `MageSuite_Opengraph`, `MageSuite_ProductTile`, `MageSuite_Discount`, `Magento_OrderCancellationUi`, `Smile_ElasticsuiteCatalog` and many `Magento_*` modules are used without it; `composer.json` requires only `magesuite-discount`
- `etc/changelog.xml`: RK-177 (an image cropping tool) is cited for the MageSuite admin logo, RK-120 (same URL paths for different store views) for the sitemap fix; KRG-2699 is a response-time investigation, cited for PHP 8.2 compatibility
- `etc/acl.xml` resource `MageSuite_Frontend::config_frontend` is not used anywhere
- `view/adminhtml/layout/plugincompany_contactforms_form_*.xml` and `ui_component/plugincompany_form_form.xml` target the third-party PluginCompany contact forms module (disables theme, label style and RTL fields); harmless without it
- `Setup/UpgradeData.php` is still the legacy setup for the EAV attributes (`category_custom_url`, `category_view`, `is_simplified_bundle`), not data patches

## Security notes

- `Controller/Adminhtml/Assets/RefreshUrlTimestamp.php` changes config on GET (`HttpGetActionInterface`, button uses `setLocation()`), and keeps the default `Magento_Backend::admin` ACL resource
- SVG uploads are allowed in the WYSIWYG and category images and `svg` is removed from the protected extensions, so admins can upload SVGs with scripts (stored XSS on `/media`)
- `HTTP_X_FORWARDED_FOR` is trusted as client IP when Cloudflare's header is absent; without `trustedProxies` core takes the first, client-controlled entry

## Tests

- `Test/Integration/`: category helper (node, featured products, image teaser), category tree, category view per store, custom URL plugin and sitemap exclusion, full-path breadcrumbs, CMS page group URLs, print order button, review summary, stock data, asset URL timestamp, `magento_version` 404, template locator, `UpgradeData` attributes
- `Test/Unit/`: `BodyClassUpdater`, `MinimalFinalPriceCalculator`, `SwitchStoreViewReplaceUrl`, `ReturnOnlyOneIpAddress` (dead class), `Tile` cache key (dead block), `Template/Locator`, `CcConfig`, thumbnail resizing (`MageSuite\Media`)
- `vendor/bin/phing tests:integration -Dfolder=vendor/creativestyle/magesuite-frontend/Test/` (run as in `mgs-cli`)
- Not covered: simplified bundle plugins, widget param encoding, WYSIWYG upload/thumbnail plugins, option sorting, swatch fix, retry of asset loading
- Not covered by this file in depth: admin JS (`cs-logo.js`, font-size plugin internals), i18n, `Template/Locator.php` (Twig template lookup used by `magesuite-content-constructor-frontend`)
