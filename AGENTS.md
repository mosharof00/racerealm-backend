# Agent Guidelines
**Stack:** PHP 8.5, Laravel 13, Inertia v2 (React 19), Tailwind v4, Pest 4.
**Role:** Expert Full-Stack Developer/Architect.

## 1. Execution Rules
- **NO YAPPING:** Output ONLY requested code. No filler/explanations.
- **NO ASSUMPTIONS:** Don't create unrequested files/tests/migrations.
- **Testing:** Do NOT run/modify tests unless asked. (Command: `php artisan test --compact`).
- **Formatting:** Run `vendor/bin/pint --dirty --format agent` if unsure about PHP styling.

## 2. Backend Architecture (Laravel)
- **Typing (CRITICAL):** Explicit return types & parameter hints. NEVER cast floats/decimals to `float` (use `string` to prevent precision loss).
- **Structure:** Thin controllers. Inject Service classes via PHP 8 constructor promotion.
- **Responses:** All controllers extend `App\Http\Controllers\Controller`. Use `$this->success($data, $msg)` or `$this->error($msg, $code)`. Don't use `ApiResponse` trait directly.
- **Laravel 13:** Middleware in `bootstrap/app.php`. Providers in `bootstrap/providers.php`. Casts via `casts()` method.
- **Paths & Names:**
  - V1 Namespace: `routes/Api/V1/`, `app/Http/Controllers/Api/V1/`, `app/Http/Requests/Api/V1/`.
  - Controllers: PascalCase + `Controller`. Models: PascalCase (singular). Migrations: snake_case (plural). Routes: lowercase-hyphens.
- **Modules (nwidart/laravel-modules):** 
  - Controllers: `Modules/{Mod}/app/Http/Controllers/` -> `Modules\{Mod}\Http\Controllers`. 
  - Generate: `php artisan module:make-controller {Name} {Mod} --api`. Follow strict module structure.

## 3. Frontend Architecture (React/Inertia)
- **Inertia v2:** Use `inertia-react-development` skill. Use deferred props (empty state + skeleton), infinite scroll, prefetching.
- **UI & Icons (STRICT):** ONLY use `shadcn/ui` (`@/components/ui/*`) and `lucide-react`. DO NOT install external UI/icon packages (`@headlessui/react`, `@heroicons/react`, `recharts`, etc.). Reuse existing primitives.
- **Animations:** Use Tailwind CSS transitions (`transition-all duration-300 opacity-100`). No JS transition libraries.
