# Reward Tiers + Points Config (Ecommerce module)

## Table reward_tiers
id, name, slug(unique), min_points(int), color(varchar20 null), sort_order(int), status(varchar20 'active'), timestamps.
Seeder: Bronze(0,#CD7F32) Silver(5000,#C0C0C0) Gold(10000,#FFD700) Platinum(20000,#E5E4E2).
Tier calc: highest min_points <= users.lifetime_points.

## Admin pages (Ecommerce module, role:admin|super-admin)
1. /ecommerce/reward-tiers  -> RewardTierController index/store/update/destroy/reorder (VirtuesIndex.tsx clone, drag-drop)
2. /ecommerce/points-config -> PointsConfigController show/update (Apple-settings clone, env via Settings\EnvironmentSettingsService)
   env: POINTS_PER_DOLLAR=10, POINTS_REDEMPTION_ENABLED=true, MIN_POINTS_REDEEM=100

## Files
migration, RewardTierSeeder, Models/RewardTier, Services/RewardTierService,
Http/Controllers/Web/RewardTierController + PointsConfigController,
Http/Requests/StoreRewardTierRequest + UpdateRewardTierRequest + UpdatePointsConfigRequest,
routes/web.php, config/config.php (points defaults via env()),
resources/js/Pages/ecommerce/reward-tiers/index.tsx + points-config/show.tsx,
main app resources/js/Config/admin/menu.ts (+Ecommerce section).

## Verify: 3 pass + final (wiring, flow trace, brace balance)
## Out of scope this phase: shop items/cart/orders/wishlist + participant tier API.

---
## BUILD COMPLETE + VERIFIED (2026-07-23)

Files created (13):
- database/migrations/2026_07_23_120001_create_reward_tiers_table.php
- database/seeders/RewardTierSeeder.php (+registered in EcommerceDatabaseSeeder)
- app/Models/RewardTier.php
- app/Services/RewardTierService.php (forPoints/create/update/delete/reorder + uniqueSlug)
- app/Http/Controllers/Web/RewardTierController.php (index/store/update/destroy/reorder)
- app/Http/Controllers/Web/PointsConfigController.php (show/update via Settings\EnvironmentSettingsService)
- app/Http/Requests/{StoreRewardTier,UpdateRewardTier,UpdatePointsConfig}Request.php
- routes/web.php (prefix /ecommerce, role:admin|super-admin)
- config/config.php (points_per_dollar / points_redemption_enabled / min_points_redeem via env)
- resources/js/Pages/ecommerce/reward-tiers/index.tsx (VirtuesIndex clone, drag-drop)
- resources/js/Pages/ecommerce/points-config/show.tsx

Changed:
- resources/js/Config/admin/menu.ts (+Ecommerce section: Reward Tiers, Points Config; +Coins/Trophy icons)
- .env + .env.example (POINTS_PER_DOLLAR=10, POINTS_REDEMPTION_ENABLED=true, MIN_POINTS_REDEEM=100)

Verification (3 pass + final) ALL GREEN:
- Pass 1: 13 files exist; routes<->controller<->service wiring 1:1; PHP+TSX brace balance OK
  (RewardTierSeeder []=2 was FALSE POSITIVE — '#' in color hex strings tripped the comment stripper; raw 13/13 balanced).
- Pass 2: flow-traced all endpoints; frontend URLs match routes; verbs correct (post/patch/delete/reorder);
  route-model binding by id matches frontend sending tier.id; no route collision (reorder POST vs {rewardTier} PATCH/DELETE).
- Pass 3: Inertia page names match file paths; cross-module service namespace correct; seeder registered;
  config key resolves; menu structure valid; module enabled; all TSX imports (@/layouts, @/components/ui) exist.
- Final: flash.success shared via HandleInertiaRequests; 'role' middleware alias registered (Spatie);
  auth/verified/role pattern matches Monetization module.

SERVER STEPS (no PHP on WSL):
1. php artisan module:migrate Ecommerce   (or php artisan migrate)
2. php artisan module:seed Ecommerce       (or db:seed --class=...RewardTierSeeder) -> 4 default tiers
3. npm run build (or dev) -> compile new tsx pages + Wayfinder (user runs)
4. php artisan optimize:clear (points config controller triggers this on save automatically)

OUT OF SCOPE (next phase): shop items/categories/cart/orders/wishlist tables+API, participant tier API,
item points_cost = price * points_per_dollar wiring, User::currentTier() accessor.

---
## REVISION (2026-07-23): removed sort_order, min_points is unique + drives order

User feedback: no manual sort. Order is DERIVED from min_points; min_points must be unique.
Changes:
- Migration: dropped sort_order column; min_points now ->unique().
- Model: removed sort_order from fillable + casts.
- Service: removed reorder() method + DB import + sort_order assignment on create.
- Controller: removed reorder() action + Request import; index() orders by min_points only, no sort_order in payload.
- Routes: removed POST /reorder.
- FormRequests: Store adds unique:reward_tiers,min_points; Update adds Rule::unique()->ignore(current id);
  both add a friendly min_points.unique message.
- Seeder: removed sort_order (order is implicit via min_points 0/5000/10000/20000).
- Frontend index.tsx: removed all drag-drop (GripVertical col, Lock/Unlock button, drag handlers,
  reorder route, useRef/useEffect for rows). Table renders server-ordered tiers directly.
Re-verified: no sort_order/reorder/drag remnants; PHP balance all OK; frontend URLs match routes;
controller = index/store/update/destroy; service = forPoints/create/update/delete.
