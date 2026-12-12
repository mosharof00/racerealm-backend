<?php

namespace App\Providers;

use App\Events\EventJoined;
use App\Http\Responses\LoginResponse;
use App\Listeners\AwardFirstEventBadge;
use App\Listeners\SendEventJoinedNotification;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->registerObservers();

        // this bcz of in likes table i give short name
        Relation::enforceMorphMap([
            'post' => Post::class,
            'comment' => Comment::class,
            'profile' => User::class,
        ]);

        Event::listen(
            EventJoined::class,
            AwardFirstEventBadge::class,
        );

        Event::listen(
            EventJoined::class,
            SendEventJoinedNotification::class,
        );

        if (request()->is('api/*')) {
            request()->headers->set('Accept', 'application/json');
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(
            fn (): ?Password => app()->isProduction()
                ? Password::min(12)
                    ->mixedCase()
                    ->letters()
                    ->numbers()
                    ->symbols()
                    ->uncompromised()
                : null,
        );
    }

    private function registerObservers(): void {}
}
