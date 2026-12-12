# Ecommerce Module — Full Build Plan (Race Realm)

> WooCommerce-style, config-driven ecommerce for the Race Realm rewards shop.
> Laravel 13 nWidart module. Admin = Inertia+React (VirtuesIndex CRUD pattern).
> API = participant-facing (JWT auth:api, $this->success() envelope).
> EVERYTHING toggleable via config/config.php so features can be turned off.

## 0. Design principles
- Config-driven: config/config.php flags gate features (variations, downloads, attributes,
  inventory, reviews, seo, tax, gallery, points_redemption, wishlist, promo_codes). Turning a
  flag off hides its admin UI, skips its routes/validation, and omits it from API payloads.
- Follows existing conventions: Route -> thin Controller -> Service -> FormRequest (see
  racerealm-api-pattern skill), slug route keys, Helper::makeSlug, protected-file heredoc writes,
  cached counters, .ai_plan doc sync, 3-pass verification.
- Money DECIMAL(12,2) as string; points INTEGER; enums as VARCHAR + app const; soft deletes on
  mutable rows; JSON for images/galleries/dimensions/attribute-values.

## 1. Product types (config: ecommerce.product_types)
- simple      : single price + stock
- variable    : has variations (per-variation price/sku/stock/image/weight/dims)
- downloadable: digital files (gated by config.downloadable_enabled)
Each type toggled individually; if variable disabled, variation tab/routes hidden.

## 2. Database tables (all in Modules/Ecommerce/database/migrations)
Already built:  reward_tiers.
Existing spec (main .ai_plan) to (re)build inside module:
- shop_categories   : id,name,slug,parent_id(nullable self-ref),icon_url,description,status,timestamps,softDeletes
- shop_tags         : id,name,slug,timestamps  (+ pivot shop_item_tag)
- shop_items (products): id,category_id(nullable),name,slug,type(simple|variable|downloadable),
     short_description,description(long/html),images(JSON),status(draft|published|inactive),
     is_featured, regular_price DECIMAL, sale_price DECIMAL nullable, points_price INT nullable,
     sku nullable, manage_stock bool, stock_quantity INT, stock_status(in_stock|out_of_stock),
     weight DECIMAL nullable, length/width/height DECIMAL nullable, tax_status(taxable|shipping|none),
     downloadable bool, virtual bool, ratings_avg DECIMAL, ratings_count INT,
     published_at, timestamps, softDeletes. Indexes: slug,status,category_id,is_featured,type.
- shop_item_attributes  : id,shop_item_id,name,values(JSON: ["Red","Blue"]),is_visible bool,used_for_variations bool,sort_order
- shop_item_variations  : id,shop_item_id,sku,regular_price,sale_price,image_url,weight,
     length,width,height,manage_stock,stock_quantity,stock_status,attribute_values(JSON: {color:Red,size:M}),timestamps
- shop_item_downloads   : id,shop_item_id,name,file_url,download_limit nullable,expiry_days nullable  (config-gated)
- shop_item_seo         : id,shop_item_id UNIQUE,focus_keyword,seo_title,meta_description,
     og_title,og_description,og_image,canonical_url,noindex bool  (config-gated: seo_enabled)
- shop_item_tag (pivot) : shop_item_id, shop_tag_id
- carts / cart_items    : cart(user_id unique); cart_item(cart_id,shop_item_id,variation_id nullable,quantity,price_snapshot,points_snapshot)
- wishlists             : id,user_id,shop_item_id,unique(user_id,shop_item_id)  (config-gated: wishlist_enabled)
- orders                : id,uid unique,user_id,status(pending|processing|shipped|delivered|cancelled|refunded),
     payment_method(cash|points),subtotal,discount_amount,tax_amount,shipping_amount,total,points_used INT,
     promo_code_id nullable,shipping_address JSON,billing_address JSON,note,placed_at,timestamps,softDeletes
- order_items           : id,order_id,shop_item_id,variation_id nullable,name_snapshot,sku_snapshot,
     unit_price,points_price,quantity,line_total,download_urls JSON nullable
- promo_codes           : id,code unique,discount_type(percentage|fixed),discount_value,min_purchase,
     max_uses,used_count,per_user_limit,starts_at,expires_at,status,timestamps  (config-gated: promo_enabled)
- product_reviews       : id,shop_item_id,user_id,rating(1-5),title,body,status(pending|approved|rejected),
     timestamps,unique(shop_item_id,user_id)  (config-gated: reviews_enabled)

## 3. config/config.php (the master switch — user's key ask)
return [
  'name' => 'Ecommerce',
  // points/rewards (already added)
  'points_per_dollar' => env(...), 'points_redemption_enabled' => env(...), 'min_points_redeem' => env(...),
  // FEATURE FLAGS
  'features' => [
    'variable_products'   => env('SHOP_VARIABLE_PRODUCTS', true),
    'downloadable'        => env('SHOP_DOWNLOADABLE', false),   // user example: false -> downloads off everywhere
    'virtual'             => env('SHOP_VIRTUAL', false),
    'attributes'          => env('SHOP_ATTRIBUTES', true),
    'inventory'           => env('SHOP_INVENTORY', true),
    'reviews'             => env('SHOP_REVIEWS', true),
    'seo'                 => env('SHOP_SEO', true),
    'tax'                 => env('SHOP_TAX', true),
    'gallery'             => env('SHOP_GALLERY', true),
    'wishlist'            => env('SHOP_WISHLIST', true),
    'promo_codes'         => env('SHOP_PROMO', true),
    'points_redemption'   => env('POINTS_REDEMPTION_ENABLED', true),
    'cash_checkout'       => env('SHOP_CASH_CHECKOUT', true),
  ],
  'currency' => env('SHOP_CURRENCY', 'AED'),
  'currency_symbol' => env('SHOP_CURRENCY_SYMBOL', 'AED'),
  'low_stock_threshold' => env('SHOP_LOW_STOCK', 5),
];
Helper: ecommerce_feature('downloadable') wrapper -> config('ecommerce.features.downloadable').
Gate everywhere: admin menu items, route groups (abort 404 if disabled), FormRequest rules
(conditional), API response fields, blade/tsx tab visibility.

## 4. Admin (Web, Inertia) — role:admin|super-admin, prefix /ecommerce
Pages (VirtuesIndex CRUD pattern + tabbed product editor):
- reward-tiers (DONE), points-config (DONE)
- categories : index CRUD (tree w/ parent_id) 
- tags       : index CRUD
- products   : index (list, filters: type/category/status/search) + create/edit (tabbed editor):
    Tab 1 General: name, slug(auto), short_description, description(rich), regular/sale price,
      points_price, tax_status(if tax on), type selector
    Tab 2 Inventory (if inventory on): sku, manage_stock, stock_quantity, stock_status(auto from qty)
    Tab 3 Attributes (if attributes on): repeatable name + values(| separated) + visible + used_for_variations
    Tab 4 Variations (if variable + type=variable): generate from attributes / manual; per-variation
      price/sku/stock/image/weight/dims/stock_status; "Save All Variations"
    Tab 5 Downloads (if downloadable on + downloadable=true): repeatable file rows
    Tab 6 SEO (if seo on): focus_keyword, search preview, seo_title(counter+ideal bar),
      meta_description(counter+ideal), + live SEO analysis traffic lights
    Sidebar: publish(status/visibility/date), categories(checkbox tree), tags, featured image, gallery
- orders     : index (filters status/date/search) + show (items, customer, address, status update, refund)
- promo-codes (if promo on): index CRUD + toggle
- reviews (if reviews on): moderation queue (approve/reject)

## 5. Participant API (JWT auth:api, prefix api/v1/shop)
- GET  /shop/categories
- GET  /shop/items                (filter category/type/search/sort/price range; only published)
- GET  /shop/items/{slug}         (variations, attributes, gallery, seo, is_wishlisted, reviews summary)
- GET  /shop/items/{slug}/reviews (if reviews on)   POST /shop/items/{slug}/reviews
- wishlist (if on): GET /wishlist, POST /wishlist/{slug}, DELETE /wishlist/{slug}
- cart: GET /cart, POST /cart/items, PUT /cart/items/{id}, DELETE /cart/items/{id}
- checkout: POST /checkout (payment_method cash|points; validate points_balance/stock/promo)
- orders: GET /orders, GET /orders/{uid}
- tiers: GET /me/tier (current tier from lifetime_points via RewardTierService)

## 6. Services (app/Services)
CategoryService, TagService, ProductService, VariationService, AttributeService,
CartService, CheckoutService (points+cash, stock decrement, promo apply, order+order_items),
OrderService, WishlistService, ReviewService, PromoCodeService, SeoService,
RewardTierService (DONE). All: Auth/role guards, DB::transaction, Log::error, feature-flag checks.

## 7. Models (app/Models) — 1 per table, fillable+casts, relations, HasStorageUrl accessors for images,
computed is_wishlisted/is_on_sale/final_price/is_in_stock, cached counters increment/decrement.

## 8. Cross-cutting
- SEO analysis (traffic lights) computed client-side in the SEO tab + optional server SeoService::analyze().
- Stock auto-status: stock_status derived from stock_quantity when manage_stock=true.
- points_price auto = round(regular_price * points_per_dollar) unless admin overrides.
- Menu.ts: expand Ecommerce section (Products, Categories, Tags, Orders, Promo Codes, Reviews,
  Reward Tiers, Points Config) — each hidden if its feature flag is off.

## 9. Build phases (each phase = build + 3-pass verify + doc sync)
Phase A (DONE): reward_tiers + points-config.
Phase B (DONE): config feature-flags file + ecommerce_feature() helper + menu gating.
Phase C (DONE): categories + tags (admin CRUD + API).
Phase D (DONE): products core (simple) — table, model, admin general/inventory/seo tabs, list, API list/show.
Phase E (DONE): attributes + variations (variable products).
Phase F (DONE): cart + checkout (points + cash) + orders (admin + API).
Phase G (DONE): wishlist + reviews + promo codes (all flag-gated).
Phase H (DONE): downloads (flag-gated) + final polish + full 3-pass verification.

## 10. Verification (every phase)
Pass 1 wiring+balance, Pass 2 flow trace each endpoint, Pass 3 gaps+feature-gating+doc sync, Final read.

## Open questions for user before Phase B
1. Currency: AED confirmed? symbol?
2. Downloadable default OFF (per your example) — confirm.
3. Reviews: users can write, or admin-only seed? Moderation needed?
4. Checkout: points AND cash both, or points-only for now? (cash needs a gateway later)
5. Tax: flat rate, per-product, or off for now?
