# Product Create/Edit Form — Config-Friendly Rebuild Plan

> Goal: product create + edit pages fully driven by config/ecommerce.features.*
> Turn a flag off -> its tab/field/dropzone disappears in UI, its validation is
> skipped server-side, and it is never written to DB. One master switch per feature.

## 1. Feature flags (config/config.php -> ecommerce.features)
Existing: variable_products, downloadable, virtual, attributes, inventory, reviews,
seo, tax, gallery, wishlist, promo_codes, points_redemption, cash_checkout.
NEW added:
- featured_image (SHOP_FEATURED_IMAGE, default true) -- featured image dropzone
- short_description (SHOP_SHORT_DESC, default true) -- short description textarea

## 2. Flag -> UI element -> DB column mapping
| Flag                | UI (create/edit)                         | DB target                              |
|---------------------|------------------------------------------|----------------------------------------|
| featured_image      | Featured Image dropzone (sidebar)        | shop_items.featured_image              |
| gallery             | Gallery multi-dropzone (sidebar)         | shop_items.images (JSON)               |
| seo                 | SEO tab (button + panel)                 | shop_item_seo (1:1 row)                |
| variable_products   | type=variable option + Variations tab    | shop_items.type + shop_item_variations |
| attributes          | AttributeManager block in Variations tab | shop_item_attributes                   |
| inventory           | Inventory tab (sku/stock/manage_stock)   | shop_items.stock_* / manage_stock      |
| tax                 | tax_status select (General)              | shop_items.tax_status                  |
| downloadable        | type=downloadable option                 | shop_items.downloadable                |
| virtual             | virtual checkbox (Inventory)             | shop_items.virtual                     |
| short_description   | short_description textarea (General)     | shop_items.short_description           |
| points_redemption   | points_price field (General)             | shop_items.points_price                |

Always-on (never gated): name, slug(auto), type=simple, regular_price, sale_price,
sale_end_date, description, status, is_featured, category, tags.

## 3. Gating enforced at 3 layers (defense in depth)
- FRONTEND: features?.<flag> !== false wraps each tab button + panel + field.
  Tab list built dynamically so a hidden tab never stays the active tab.
- REQUEST (StoreProductRequest/UpdateProductRequest): rules for gated keys only
  added when ecommerce_feature('<flag>') is true; else key is stripped in
  prepareForValidation() so stale client data cannot leak in.
- SERVICE (ProductService): each block wrapped in ecommerce_feature() guard so
  even a crafted POST cannot write a disabled feature.

## 4. DB layer on save (one DB::transaction)
shop_items (parent, 1 row)
  -> shop_item_tag pivot (tag_ids sync)              [always]
  -> shop_item_seo (updateOrCreate)                  [if seo]
  -> shop_item_attributes (N rows, replace)          [if attributes]
  -> shop_item_variations (M = cartesian rows)       [if variable_products and type=variable]
Gallery = shop_items.images JSON column (not a table). Featured = single path column.

## 5. Variant model (unchanged, documented)
Attributes (Color=[Red,Blue], Size=[S,M]) -> cartesian product -> M variation rows.
Each variation = own sku/regular_price/sale_price/points_price/stock/weight/dims/image,
combo stored in shop_item_variations.attribute_values JSON.
Backend regenerates combos from attributes (source of truth); client variation data
is overlaid by matching attribute_values key. Create page = inline editor; Edit page =
VariationCard (individually saved via /variations/{id}).

## 6. Bugs fixed alongside gating
1. create.tsx: .post() -> .post(url,{forceFormData:true}) so files upload.
2. ProductService: add use ...ShopItemVariation import (fatal on SKU auto-gen).
3. ProductService::create: variation-generate guard moved OUT of attributes-empty
   check; runs when type=variable regardless of attributes presence.
4. ProductService::create: SEO was NEVER saved on create -- added updateOrCreate.
5. create.tsx: added missing UI (SEO tab, gallery, tags, short_description,
   is_featured, tax_status, virtual) -- parity with edit.tsx, all gated.

## 7. Verification
- npx tsc --noEmit clean for both tsx files.
- PHP lint (php -l) on ProductService + both FormRequests.
- Flag matrix trace: toggle seo/gallery/featured_image/attributes off -> confirm
  hidden in UI, stripped in request, skipped in service.
