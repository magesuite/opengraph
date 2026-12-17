# MageSuite_Opengraph

## Overview

- Module: `MageSuite_Opengraph`
- Namespace: `MageSuite\Opengraph`
- Package: `creativestyle/magesuite-opengraph`
- GitLab repo: `magesuite/opengraph`
- Project: reusable MageSuite module
- Depends on (only `Magento_Catalog` is sequenced):
  - `Magento_Catalog`, `Magento_Cms`, `Magento_Theme` (logo block), `Magento_UrlRewrite`: tag sources
  - `Magento_ConfigurableProduct`, `Magento_Bundle`: type constants in the price mappers
  - `Magento_Downloadable`: `Helper\File` used for the CMS image size in the admin form
  - `Magento_MediaStorage`: uploader for CMS images
- Admin config: MageSuite tab, section `facebook`, group `opengraph`
- ACL: `MageSuite_Opengraph::config_facebook`; CMS image upload uses `Magento_Cms::page`
- Config reader: `Helper/Configuration.php`

## Summary

Renders Open Graph (`og:*`), `product:*` and `fb:app_id` meta tags in the storefront head for every page type, with page-type specific providers for CMS pages, categories and products (title, description, image, type, URL, locale, price, sale price, availability, brand, color, size, category). It adds Open Graph title, description, image and type fields to products, categories (also Adobe Commerce staging) and CMS pages, with a preview table in each admin form, and lets other packages add providers and post-processors through DI.

## Features

### 1. Tag rendering and provider pipeline

- Entry: `Plugin/Framework/View/Page/Config/Renderer/AddTagsToHeadMeta.php`, `afterRenderMetadata` on `Magento\Framework\View\Page\Config\Renderer`, `etc/frontend/di.xml`, sortOrder 10
- Config: `facebook/opengraph/is_enabled` (default `1`), `fb_app_id`, `default_image` (upload to `media/opengraph/store/default_image/`), store scope
- Logic:
  - `Helper/PageType.php`: route `cms` or `catalog` only; registry `product` -> `product`, `current_category` -> `category`, else the route name; everything else is `default`
  - `Service/TagsCollector.php`: providers from DI argument `dataProviders[<pageType>][<name>] = {class, sortOrder}`, merged with `array_replace` in sort order (later wins), then every `tagPostProcessors` item (`TagsPostProcessorInterface`, P2G-2884)
  - `General` (sortOrder 10 on every type): fb:app_id, title/description from page config, image = default image or logo, URL, locale
  - empty values are skipped; on output the value goes through `strip_tags()` and only `"` is replaced with `&quot;`: it is the only character that can end a double-quoted attribute, so any value without `"` renders byte-identical to the unescaped output and browsers decode entity references (`&apos;`, `&amp;copy;`, semicolonless `&copy`, `&#169`) as before; `Escaper::escapeHtml()`, `htmlspecialchars()` and decode-then-escape each changed the text of some of these, so do not swap them in; the property name through `escapeHtml()` (MU-479)
- Gotchas:
  - other packages extend the pipeline: `magesuite-frontend` (category `image_teaser`, 25), `magesuite-seo-link-masking` (category URL, 40), `magesuite-seo-canonical` (canonical URL on default/cms, post-processor `category_og_url_pagination` aligning `og:url` with canonical on paginated categories); keep provider keys and sort orders stable
  - escaping happens only in the renderer plugin; tag values from providers and post-processors stay raw. MU-215 escaped in `Model/Tag::setValue()` and was reverted, do not move escaping back into the tag model
  - providers are shared instances that accumulate `$tags`; calling `getTags()` for two page types in one request mixes results

### 2. Product tags

- Entry: `DataProviders/Product.php` (20), `DataProviders/ProductAdditional.php` (30) with `Mapper/Product.php` items from `etc/di.xml`
- DB: product EAV `og_title`, `og_description`, `og_image` (media image), `og_type` (source `Model/Entity/Attribute/Source/Type.php`: article, product, website), group "Social Media"; legacy `Setup/InstallData.php` / `UpgradeData.php`; image sizes `og_image`, `product_base_image` (265x265) in `etc/view.xml`
- Logic:
  - title: `og_title` > `meta_title` > page title > name; description: `og_description` > `meta_description` > `short_description` > page description > `description`, tags stripped
  - image: `og_image` role if set, else base image; `og:type` defaults to `product` (IPET-3790)
  - `product:availability` = `in stock` / `out of stock` from `isSalable()` (IPET-3790, previously wrong values); `product:condition` = `new`; price, sale price (only when final < regular), sale price dates, pretax price, brand/color/size option labels
  - non-simple products with store 0 are switched to the default store view while mapping (MOV-861, parallel price indexer)
- Gotchas:
  - in `Price`, `SalePrice` and `PreTaxPrice` the condition `type != configurable || type != bundle` is always true, so the "highest child price" branch for configurable/bundle never runs

### 3. Category and CMS tags

- Entry: `DataProviders/Category.php` (20), `CategoryOpengraphImage.php` (30), `Cms.php` (20), `CmsOpengraphImage.php` (30)
- DB: category EAV `og_title`, `og_image`, `og_description`, `og_type`; `cms_page.og_title`, `og_description`, `og_image`, `og_type` (`etc/db_schema.xml`)
- Logic:
  - category `og:url` from the URL rewrite whose target path is the current path info; `og:type` defaults to `website`
  - CMS `og:type` defaults to `website` on the configured home page, else `article`; CMS image falls back to `cms_image_teaser`
  - CMS images upload via `Controller/Adminhtml/Image/Upload.php` (POST, route `opengraph`) into `media/opengraph/cms/` (jpg, jpeg, gif, png, svg); category images use core `catalog/category_image/upload`
- Gotchas:
  - `Observer/BeforeCmsPageSave.php` (global `cms_page_save_before`) sets `og_image` to null whenever the request has params but no `og_image`; saves from the CMS grid inline edit, mass actions or other controllers wipe the image
  - same-name CMS uploads get a new filename; existing page references and the old file remain unchanged
  - the CMS image size in the admin form needs `Magento_Downloadable`

### 4. Admin preview

- Entry: `Block/Adminhtml/Preview.php` + `view/adminhtml/templates/preview.phtml`, inserted into `product_form`, `category_form`, `catalogstaging_category_update_form`, `cms_page_form`; `Plugin/Cms/Model/Page/DataProvider/AfterCmsEditDataProvider.php` (global, sortOrder 10) converts the stored CMS image name to uploader data
- Logic: runs the frontend tag collector in admin; `og:url` is rewritten to the store from the `store` param

## Known inaccuracies

- the category `og_image` note says it falls back to the image teaser; that fallback comes from `magesuite-frontend`, not this module
- `Helper\Configuration::geDefaultImage()` is misspelled
- `etc/module.xml` keeps `setup_version` 1.0.4 for the legacy install/upgrade scripts

## Tests

- `Test/Unit/`: `TagFactory`, `PageType`, `Tag`, `Availability` mapper, `CmsImageDataProvider`, `UploadImage` URL (MGS-5881)
- `Test/Integration/`: every data provider, `TagsCollector`, `Configuration`, CMS image upload controller
- `vendor/bin/phing tests:integration -Dfolder=vendor/creativestyle/magesuite-opengraph/Test/Integration/` (run as in `mgs-cli`)
- `Test/Integration/Plugin/.../AddTagsToHeadMetaTest.php`: quote escaping and no double encoding in the rendered head (MU-479)
- Not covered: price mappers, `BeforeCmsPageSave`, post-processors
